<?php

declare(strict_types=1);

namespace App\Crm;

use App\Admin\Command\NotifyUser;
use App\Admin\Repository\AdminUserRepository;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * One line in the bell of every active back-office user, for work that belongs to everybody. Called inside a handler,
 * it commits with its cause, as `NotifyUser` does.
 */
final class NotifyEverybody
{
    public function __construct(
        private readonly AdminUserRepository $users,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    /**
     * @param string $text German, at most 200 characters
     * @param string $path starts with `/admin`
     */
    public function __invoke(string $text, string $path): void
    {
        foreach ($this->users->active() as $user) {
            $this->commandBus->dispatch(new NotifyUser($user->id(), $text, $path));
        }
    }
}
