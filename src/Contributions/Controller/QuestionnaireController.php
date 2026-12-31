<?php

declare(strict_types=1);

namespace App\Contributions\Controller;

use App\Contributions\Command\RemoveFile;
use App\Contributions\Command\SaveStep;
use App\Contributions\Command\StoreFiles;
use App\Contributions\Command\SubmitQuestionnaire;
use App\Contributions\Event\ContributionsEvents;
use App\Contributions\Event\InvitationStateChanged;
use App\Contributions\Exception\QuestionnaireIncomplete;
use App\Contributions\Exception\SubmissionClosed;
use App\Contributions\Exception\UploadLimitReached;
use App\Contributions\Form\QuestionnaireStepType;
use App\Contributions\Mailer\SubmissionMailer;
use App\Contributions\Questionnaire\Field;
use App\Contributions\Questionnaire\FieldType;
use App\Contributions\Questionnaire\Questionnaires;
use App\Contributions\Questionnaire\Step;
use App\Contributions\Questionnaire\StepAnswers;
use App\Contributions\ReadModel\FileDetail;
use App\Contributions\ReadModel\FileQuery;
use App\Contributions\ReadModel\InvitationQuery;
use App\Contributions\ReadModel\SubmissionQuery;
use App\Contributions\ReadModel\UsableInvitation;
use App\Contributions\ReadModel\VenueChoiceQuery;
use App\Contributions\ValueObject\FileKind;
use App\Contributions\ValueObject\IncomingFile;
use App\Contributions\ValueObject\InvitationState;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\ClickableInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The steps of a questionnaire and its thank-you page (#98, R-91, R-94). Every way forwards and back saves, and so do
 * the buttons that upload and remove a file, which return to their step (#102). No answer here is a thrown 404: the router's message would put the token into the log.
 */
final class QuestionnaireController extends AbstractController
{
    public function __construct(
        private readonly InvitationQuery $invitations,
        private readonly SubmissionQuery $submissions,
        private readonly VenueChoiceQuery $venues,
        private readonly FileQuery $files,
        private readonly Questionnaires $questionnaires,
        private readonly StepAnswers $stepAnswers,
        private readonly MessageBusInterface $commandBus,
        private readonly ContributionsEvents $events,
        private readonly SubmissionMailer $mailer,
        private readonly RateLimiterFactoryInterface $contributionSaveLimiter,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route(path: ['de' => '/einladung/{token}/schritt/{step}'], name: 'invitation_step', requirements: ['step' => '\d{1,2}'], methods: ['GET', 'POST'])]
    public function step(string $token, int $step, Request $request): Response
    {
        $invitation = $this->invitations->byToken($token, $this->clock->now());
        if (null === $invitation) {
            return $this->unavailable();
        }

        $submission = $this->submissions->byInvitation($invitation->id);
        $questionnaire = $this->questionnaires->for($invitation->kind);
        $answers = $submission->answers ?? $questionnaire->prefill($invitation);
        $steps = $questionnaire->steps($answers);
        $current = $steps[$step - 1] ?? null;
        if (null === $current) {
            return $this->redirectToRoute('invitation', ['token' => $token]);
        }
        if (null !== $submission?->submittedAt) {
            return $this->redirectToRoute('invitation_thanks', ['token' => $token]);
        }

        $firstIncomplete = Step::firstIncomplete($steps, $answers);
        if (null !== $firstIncomplete && $firstIncomplete < $step) {
            return $this->redirectToRoute('invitation_step', ['token' => $token, 'step' => $firstIncomplete]);
        }

        $form = $this->createForm(QuestionnaireStepType::class, $this->stepAnswers->toForm($current, $answers), [
            // Without it the form posts to the page's own address, and a browser carries its `#dateien` on to the next steps.
            'action' => $this->generateUrl('invitation_step', ['token' => $token, 'step' => $step]),
            'step' => $current,
            'answers' => $answers,
            'with_back' => $step > 1,
        ]);
        $fileField = $current->fileField();
        $fileKind = $fileField?->type->fileKind();
        $page = fn (int $status): Response => $this->render('contributions/questionnaire/step.html.twig', [
            'invitation' => $invitation,
            'token' => $token,
            'step' => $current,
            'number' => $step,
            'total' => \count($steps),
            'form' => $form->createView(),
            'venues' => $current->has(FieldType::Venue) ? $this->venues->labels($invitation->venueId) : [],
            'files' => null === $fileKind ? [] : $this->files->ofInvitation($invitation->id, $fileKind),
            // A step with photos takes videos too (#105); they have endpoints of their own, see VideoUploadController.
            'videos' => FileKind::Photo === $fileKind ? $this->files->ofInvitation($invitation->id, FileKind::Video) : [],
            // Sending closes the upload, so the last step says it before (#109).
            'unfinished_video' => $step === \count($steps) && [] !== array_filter($this->files->ofInvitation($invitation->id, FileKind::Video), static fn (FileDetail $video): bool => !$video->isComplete()),
        ], new Response(status: $status));

        $form->handleRequest($request);
        if (!$request->isMethod('POST')) {
            return $page(Response::HTTP_OK);
        }
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $page(Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $limit = $this->contributionSaveLimiter->create($invitation->id)->consume();
        if (!$limit->isAccepted()) {
            $form->addError(new FormError($this->translator->trans('questionnaire.error.rate_limited', [], 'contributions')));
            $response = $page(Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()));

            return $response;
        }

        $new = $this->stepAnswers->fromForm($current, $form->getData(), $invitation->venueId);
        if (null === $submission) {
            $new = [...$answers, ...$new];
        }

        $stays = $this->isClicked($form, 'upload') || $this->isClicked($form, 'remove');
        $target = match (true) {
            $stays => $step,
            $this->isClicked($form, 'back') => $step - 1,
            default => $step + 1,
        };
        $isLast = $target > \count($steps);
        $removed = $this->removedFile($form, $request);
        $fragment = null !== $removed && FileKind::Video === $this->files->one($invitation->id, $removed)?->kind ? 'videos' : 'dateien';

        try {
            if (null !== $fileField && !$this->changeFiles($invitation, $form, $fileField, $removed)) {
                return $page(Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $this->save($invitation, $new, $isLast ? $step : $target);
            if ($isLast) {
                $this->send($invitation, [...$answers, ...$new]);
            }
        } catch (HandlerFailedException $exception) {
            // Sent, or an answer taken away, on another device in the meantime.
            return match (true) {
                [] !== $exception->getWrappedExceptions(SubmissionClosed::class) => $this->redirectToRoute('invitation_thanks', ['token' => $token], Response::HTTP_SEE_OTHER),
                // This step sends the person on to the first incomplete one.
                [] !== $exception->getWrappedExceptions(QuestionnaireIncomplete::class) => $this->redirectToRoute('invitation_step', ['token' => $token, 'step' => $step], Response::HTTP_SEE_OTHER),
                default => throw $exception,
            };
        }

        return $isLast
            ? $this->redirectToRoute('invitation_thanks', ['token' => $token], Response::HTTP_SEE_OTHER)
            : $this->redirectToRoute('invitation_step', ['token' => $token, 'step' => $target] + ($stays ? ['_fragment' => $fragment] : []), Response::HTTP_SEE_OTHER);
    }

    #[Route(path: ['de' => '/einladung/{token}/danke'], name: 'invitation_thanks', methods: ['GET'])]
    public function thanks(string $token): Response
    {
        $invitation = $this->invitations->byToken($token, $this->clock->now());
        if (null === $invitation) {
            return $this->unavailable();
        }

        $submission = $this->submissions->byInvitation($invitation->id);
        if (null === $submission?->submittedAt) {
            return $this->redirectToRoute('invitation', ['token' => $token]);
        }

        return $this->render('contributions/questionnaire/thanks.html.twig', [
            'invitation' => $invitation,
            'name' => $submission->answers['full_name'] ?? $invitation->name,
        ]);
    }

    /**
     * @param array<string, mixed> $answers
     *
     * @throws HandlerFailedException
     */
    private function save(UsableInvitation $invitation, array $answers, int $currentStep): void
    {
        if (true === $this->commandBus->dispatch(new SaveStep($invitation->id, $answers, $currentStep))->last(HandledStamp::class)?->getResult()) {
            $this->events->invitationStateChanged(new InvitationStateChanged($invitation->id, InvitationState::Started));
        }
    }

    /**
     * The questionnaire counts as sent before the mails go: a failed one changes nothing for the person.
     *
     * @param array<string, mixed> $answers all of them
     *
     * @throws HandlerFailedException
     */
    private function send(UsableInvitation $invitation, array $answers): void
    {
        if (true !== $this->commandBus->dispatch(new SubmitQuestionnaire($invitation->id))->last(HandledStamp::class)?->getResult()) {
            return;
        }

        try {
            $this->mailer->sendConfirmation($invitation, $answers);
            $this->mailer->sendNotice($invitation, $answers);
        } finally {
            $this->events->invitationStateChanged(new InvitationStateChanged($invitation->id, InvitationState::Submitted));
        }
    }

    /**
     * The file whose «Entfernen» was clicked. A SubmitType knows only that it was clicked; its value is the file.
     *
     * @param FormInterface<mixed> $form
     */
    private function removedFile(FormInterface $form, Request $request): ?string
    {
        $file = $this->isClicked($form, 'remove') ? $request->request->all($form->getName())['remove'] ?? null : null;

        return \is_string($file) ? $file : null;
    }

    /**
     * Removes first, then stores what came along: a person at the limit can swap a photo in one go.
     *
     * @param FormInterface<mixed> $form
     *
     * @return bool false when the files are too many or too large; the sentence is then at the field
     *
     * @throws HandlerFailedException
     */
    private function changeFiles(UsableInvitation $invitation, FormInterface $form, Field $field, ?string $removed): bool
    {
        if (null !== $removed) {
            $this->commandBus->dispatch(new RemoveFile($invitation->id, $removed));
        }

        $kind = $field->type->fileKind();
        $files = [];
        $data = $form->get($field->code)->getData();
        foreach (\is_array($data) ? $data : [$data] as $file) {
            if ($file instanceof UploadedFile) {
                $files[] = new IncomingFile($file->getPathname(), $file->getClientOriginalName(), (string) $file->getMimeType(), (int) $file->getSize());
            }
        }
        if (null === $kind || [] === $files) {
            return true;
        }

        try {
            $this->commandBus->dispatch(new StoreFiles($invitation->id, $kind, $files));
        } catch (HandlerFailedException $exception) {
            $refusal = array_first($exception->getWrappedExceptions(UploadLimitReached::class));
            if (!$refusal instanceof UploadLimitReached) {
                throw $exception;
            }
            $form->get($field->code)->addError(new FormError($this->translator->trans($refusal->messageKey, [], 'validators')));

            return false;
        }

        return true;
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function isClicked(FormInterface $form, string $name): bool
    {
        $button = $form->has($name) ? $form->get($name) : null;

        return $button instanceof ClickableInterface && $button->isClicked();
    }

    private function unavailable(): Response
    {
        return $this->render('contributions/invitation_unavailable.html.twig', response: new Response(status: Response::HTTP_NOT_FOUND));
    }
}
