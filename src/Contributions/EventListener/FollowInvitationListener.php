<?php

declare(strict_types=1);

namespace App\Contributions\EventListener;

use App\Contributions\Command\FollowInvitation;
use App\Contributions\Event\InvitationStateChanged;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The topic of an invitation follows its state (R-105). `ContributionsEvents` catches and logs what fails here.
 */
#[AsEventListener(event: InvitationStateChanged::class)]
final readonly class FollowInvitationListener
{
    public function __construct(
        private MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(InvitationStateChanged $event): void
    {
        $this->commandBus->dispatch(new FollowInvitation($event->invitationId, $event->state));
    }
}
