<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\OpenInvitation;
use App\Contributions\Repository\InvitationRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

final class OpenInvitationHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return bool whether the state changed, so that the controller publishes it
     */
    public function __invoke(OpenInvitation $command): bool
    {
        return $this->invitations->get($command->id)->open($this->clock->now());
    }
}
