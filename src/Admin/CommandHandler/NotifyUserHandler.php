<?php

declare(strict_types=1);

namespace App\Admin\CommandHandler;

use App\Admin\Command\NotifyUser;
use App\Admin\Entity\Notification;
use App\Admin\Repository\AdminUserRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final class NotifyUserHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly AdminUserRepository $users,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(NotifyUser $command): void
    {
        $user = $this->users->get($command->userId);

        $this->em->persist(new Notification($user, $command->text, $command->path, $this->clock->now()));
    }
}
