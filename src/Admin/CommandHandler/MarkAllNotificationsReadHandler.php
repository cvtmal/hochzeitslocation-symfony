<?php

declare(strict_types=1);

namespace App\Admin\CommandHandler;

use App\Admin\Command\MarkAllNotificationsRead;
use App\Admin\Repository\NotificationRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

final class MarkAllNotificationsReadHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(MarkAllNotificationsRead $command): void
    {
        $this->notifications->markAllRead($command->userId, $this->clock->now());
    }
}
