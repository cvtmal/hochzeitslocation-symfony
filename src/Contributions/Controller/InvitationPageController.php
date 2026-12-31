<?php

declare(strict_types=1);

namespace App\Contributions\Controller;

use App\Contributions\Command\OpenInvitation;
use App\Contributions\Event\ContributionsEvents;
use App\Contributions\Event\InvitationStateChanged;
use App\Contributions\Questionnaire\Questionnaires;
use App\Contributions\ReadModel\InvitationQuery;
use App\Contributions\ReadModel\SubmissionQuery;
use App\Contributions\ReadModel\UsableInvitation;
use App\Contributions\ValueObject\InvitationState;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The personal link of an invited person (#95, R-87): the start page until the first save, then the step to resume at,
 * then the thank-you page. A malformed, unknown, locked or expired token gets the same short page with a 404, rendered
 * here and not thrown, so that the token stays out of the log. `PersonalPageHeadersListener` sets the headers.
 */
final class InvitationPageController extends AbstractController
{
    /** Fetches the link for a preview in a chat or as a crawler: nobody has read the page. */
    private const string PREVIEW = '~^WhatsApp/|facebookexternalhit|bot\b~i';

    public function __construct(
        private readonly InvitationQuery $invitations,
        private readonly SubmissionQuery $submissions,
        private readonly Questionnaires $questionnaires,
        private readonly MessageBusInterface $commandBus,
        private readonly ContributionsEvents $events,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route(path: ['de' => '/einladung/{token}'], name: 'invitation', methods: ['GET'])]
    public function __invoke(string $token, Request $request): Response
    {
        $invitation = $this->invitations->byToken($token, $this->clock->now());
        if (null === $invitation) {
            return $this->unavailable();
        }

        $this->open($invitation, $request);

        $questionnaire = $this->questionnaires->for($invitation->kind);
        if (null === $questionnaire) {
            return $this->render('contributions/invitation.html.twig', ['invitation' => $invitation]);
        }

        $submission = $this->submissions->byInvitation($invitation->id);

        return match (true) {
            null === $submission => $this->render('contributions/questionnaire/start.html.twig', ['invitation' => $invitation, 'token' => $token]),
            null !== $submission->submittedAt => $this->redirectToRoute('invitation_thanks', ['token' => $token]),
            default => $this->redirectToRoute('invitation_step', ['token' => $token, 'step' => $submission->currentStep]),
        };
    }

    /**
     * Every other address below a link, with any method. Without it the router throws, and its message in the log
     * holds the token. Without `utf8: false` the pattern would not match an address that is not UTF-8 (`%FF`).
     */
    #[Route(path: ['de' => '/einladung/{token}/{rest}'], name: 'invitation_fallback', requirements: ['rest' => '.*'], defaults: ['rest' => ''], priority: -1, utf8: false)]
    public function fallback(string $token): Response
    {
        return null === $this->invitations->byToken($token, $this->clock->now())
            ? $this->unavailable()
            : $this->redirectToRoute('invitation', ['token' => $token], Response::HTTP_SEE_OTHER);
    }

    private function unavailable(): Response
    {
        return $this->render('contributions/invitation_unavailable.html.twig', response: new Response(status: Response::HTTP_NOT_FOUND));
    }

    private function open(UsableInvitation $invitation, Request $request): void
    {
        if (InvitationState::Open !== $invitation->state || 1 === preg_match(self::PREVIEW, $request->headers->get('User-Agent') ?? '')) {
            return;
        }

        if (true === $this->commandBus->dispatch(new OpenInvitation($invitation->id))->last(HandledStamp::class)?->getResult()) {
            $this->events->invitationStateChanged(new InvitationStateChanged($invitation->id, InvitationState::Opened));
        }
    }
}
