<?php

declare(strict_types=1);

namespace App\Billing\CommandHandler;

use App\Billing\Command\DisconnectBilling;
use App\Billing\Repository\BillingSettingsRepository;
use App\Shared\Messenger\CommandHandlerInterface;

final class DisconnectBillingHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly BillingSettingsRepository $settings,
    ) {
    }

    public function __invoke(DisconnectBilling $command): void
    {
        $this->settings->current()->disconnect();
    }
}
