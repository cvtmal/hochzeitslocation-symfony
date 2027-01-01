<?php

declare(strict_types=1);

namespace App\Billing\CommandHandler;

use App\Billing\Command\ConnectBilling;
use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Repository\BillingSettingsRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

final class ConnectBillingHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly BillingSettingsRepository $settings,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(ConnectBilling $command): void
    {
        $settings = $this->settings->current();
        // Somebody may have removed the client while the person agreed. Without it the connection cannot be renewed.
        if (!$settings->hasClient()) {
            throw BillingNotConfigured::missing('client_id', 'client_secret');
        }

        $settings->connect($command->tokens, $this->clock->now());
    }
}
