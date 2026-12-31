<?php

declare(strict_types=1);

namespace App\Contributions\Controller;

use App\Contributions\Command\OpenInvitation;
use App\Contributions\Event\ContributionsEvents;
use App\Contributions\Event\InvitationStateChanged;
use App\Contributions\ReadModel\InvitationQuery;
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
 * The personal page of an invited person (#95, R-87). A malformed, unknown, locked or expired token gets the same
 * short page with a 404, rendered here and not thrown, so that it carries the headers too. Nothing is shared-cached
 * or indexed (R-88).
 */
final class InvitationPageController extends AbstractController
{
    /** Fetches the link for a preview in a chat or as a crawler: nobody has read the page. */
    private const string PREVIEW = '~^WhatsApp/|facebookexternalhit|bot\b~i';

    public function __construct(
        private readonly InvitationQuery $invitations,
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
            return self::personal($this->render('contributions/invitation_unavailable.html.twig', response: new Response(status: Response::HTTP_NOT_FOUND)));
        }

        $this->open($invitation, $request);

        return self::personal($this->render('contributions/invitation.html.twig', ['invitation' => $invitation]));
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

    private static function personal(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
