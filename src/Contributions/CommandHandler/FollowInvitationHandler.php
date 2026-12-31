<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\FollowInvitation;
use App\Contributions\Repository\InvitationRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

final class FollowInvitationHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(FollowInvitation $command): void
    {
        $this->invitations->get($command->invitationId)->topic()?->follow($command->state, $this->clock->now());
    }
}
