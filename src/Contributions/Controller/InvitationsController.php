<?php

declare(strict_types=1);

namespace App\Contributions\Controller;

use App\Admin\Extension\NavigationRegistry;
use App\Contributions\Command\CreateInvitation;
use App\Contributions\Event\ContributionsEvents;
use App\Contributions\Event\InvitationStateChanged;
use App\Contributions\Exception\InvitationVenueNotFound;
use App\Contributions\Form\InvitationData;
use App\Contributions\Form\InvitationType;
use App\Contributions\Form\TakeOverData;
use App\Contributions\Form\TakeOverType;
use App\Contributions\Questionnaire\Questionnaires;
use App\Contributions\ReadModel\FileQuery;
use App\Contributions\ReadModel\InvitationQuery;
use App\Contributions\ReadModel\SubmissionDetail;
use App\Contributions\ReadModel\SubmissionQuery;
use App\Contributions\ValueObject\ContributionsFlash;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\VideoRetention;
use App\Shared\Security\ContentSecurityPolicy;
use App\Shared\Translation\LocalizedRoutes;
use App\Shared\Uid\EntityId;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The invitations in the back office (R-99): the form of a new one to a Location-Empfehlung, and the screen of one of
 * either kind. `ExpertReportOverviewController` and the page of a topic list them, `InvitationActionsController` holds
 * what the buttons post to.
 */
#[IsGranted('ROLE_EDITOR')]
#[Route('/admin/einladungen', options: [LocalizedRoutes::UNLOCALIZED => true])]
final class InvitationsController extends AbstractController
{
    public function __construct(
        private readonly InvitationQuery $invitations,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/neu', name: 'admin_invitations_new', defaults: [NavigationRegistry::ROUTE_ATTRIBUTE => 'admin_expert_reports'], methods: ['GET', 'POST'])]
    public function new(Request $request, MessageBusInterface $commandBus, ContributionsEvents $events, TranslatorInterface $translator): Response
    {
        $data = new InvitationData();
        $form = $this->createForm(InvitationType::class, $data, ['venue_url' => $this->generateUrl('admin_api_cms_curated_venues')]);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->renderForm($form, $data, $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
        }

        $id = EntityId::generate();
        try {
            $commandBus->dispatch(new CreateInvitation($id, InvitationKind::ExpertReport, (string) $data->name, $data->email, $data->profession, $data->venue, $data->note));
        } catch (HandlerFailedException $failure) {
            if ([] === $failure->getWrappedExceptions(InvitationVenueNotFound::class)) {
                throw $failure;
            }
            $form->get('venue')->addError(new FormError($translator->trans('contributions.venue.unknown', [], 'validators')));

            return $this->renderForm($form, $data, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $events->invitationStateChanged(new InvitationStateChanged($id, InvitationState::Open));
        $this->addFlash('success', ContributionsFlash::message('flash.created', ['name' => trim((string) $data->name)]));

        return $this->redirectToRoute('admin_invitations_show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}', name: 'admin_invitations_show', requirements: ['id' => Requirement::UUID], defaults: [ContentSecurityPolicy::ROUTE_ATTRIBUTE => ContentSecurityPolicy::UPLOADED_VIDEOS], methods: ['GET'])]
    public function show(string $id, Request $request, SubmissionQuery $submissions, FileQuery $files, Questionnaires $questionnaires): Response
    {
        $invitation = $this->invitations->byId($id, $this->clock->now()) ?? throw $this->createNotFoundException();
        $submission = $submissions->byInvitation($id);
        $venue = null === $submission ? null : $this->answeredVenue($submission);
        $isGuide = InvitationKind::Guide === $invitation->kind;
        $request->attributes->set(NavigationRegistry::ROUTE_ATTRIBUTE, $isGuide ? 'admin_guides' : 'admin_expert_reports');

        return $this->render('admin/contributions/invitation/show.html.twig', [
            'invitation' => $invitation,
            'submission' => $submission,
            'files' => $files->ofInvitation($id),
            'videos_deleted_on' => null === $submission?->submittedAt ? null : VideoRetention::deletionDay($submission->submittedAt),
            'steps' => null === $submission ? [] : $questionnaires->for($invitation->kind)->steps($submission->answers),
            'take_over' => null !== $submission?->submittedAt && null === ($isGuide ? $submission->guideId : $submission->expertReportId)
                ? $this->createForm(TakeOverType::class, new TakeOverData(), [
                    'action' => $this->generateUrl('admin_invitations_take_over', ['id' => $id]),
                    'venue_url' => !$isGuide && null === $venue ? $this->generateUrl('admin_api_cms_curated_venues') : null,
                ])->createView()
                : null,
            'take_over_venue' => $venue,
        ]);
    }

    /**
     * The name of the venue that was chosen from the list, null for free text and for a venue that is gone.
     */
    private function answeredVenue(SubmissionDetail $submission): ?string
    {
        $location = $submission->answers['location'] ?? null;
        $venue = \is_array($location) ? $location['venue'] ?? null : null;

        return \is_string($venue) ? $this->invitations->venueName($venue) : null;
    }

    /**
     * The combobox shows a name, and only its id was submitted: without the name the field would look empty.
     *
     * @param FormInterface<mixed> $form
     */
    private function renderForm(FormInterface $form, InvitationData $data, int $status): Response
    {
        $view = $form->createView();
        $view->children['venue']->vars['display_value'] = null === $data->venue ? '' : $this->invitations->venueName($data->venue) ?? '';

        return $this->render('admin/contributions/invitation/new.html.twig', ['form' => $view], new Response(status: $status));
    }
}
