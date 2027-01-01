<?php

declare(strict_types=1);

namespace App\Admin\CommandHandler;

use App\Admin\Command\MarkNotificationRead;
use App\Admin\Repository\NotificationRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

final class MarkNotificationReadHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(MarkNotificationRead $command): void
    {
        $this->notifications->getForUser($command->id, $command->userId)->markRead($this->clock->now());
    }
}
