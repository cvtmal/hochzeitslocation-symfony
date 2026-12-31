<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\SendInvitation;
use App\Contributions\Exception\InvitationNotSendable;
use App\Contributions\Mailer\InvitationMailer;
use App\Contributions\Repository\InvitationRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

final class SendInvitationHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly InvitationMailer $mailer,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return bool whether the mail went out
     *
     * @throws InvitationNotSendable
     */
    public function __invoke(SendInvitation $command): bool
    {
        $invitation = $this->invitations->get($command->id);
        if (null === $invitation->email() || !$invitation->isUsable($this->clock->now())) {
            throw InvitationNotSendable::forId($command->id);
        }

        return $this->mailer->send($invitation);
    }
}
