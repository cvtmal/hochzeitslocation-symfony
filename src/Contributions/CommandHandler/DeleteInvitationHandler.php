<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\DeleteInvitation;
use App\Contributions\Command\RemoveStoredFiles;
use App\Contributions\Repository\InvitationRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/**
 * The rows below the invitation go by ON DELETE CASCADE, its files after the commit.
 */
final class DeleteInvitationHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(DeleteInvitation $command): void
    {
        $this->em->remove($this->invitations->get($command->id));
        $this->commandBus->dispatch(new RemoveStoredFiles($command->id), [new DispatchAfterCurrentBusStamp()]);
    }
}
