<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\DeleteInvitation;
use App\Contributions\Repository\InvitationRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Doctrine\ORM\EntityManagerInterface;

final class DeleteInvitationHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function __invoke(DeleteInvitation $command): void
    {
        $this->em->remove($this->invitations->get($command->id));
    }
}
