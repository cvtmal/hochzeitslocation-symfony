<?php

declare(strict_types=1);

namespace App\Billing\CommandHandler;

use App\Billing\Command\SaveBillingSettings;
use App\Billing\Repository\BillingSettingsRepository;
use App\Shared\Messenger\CommandHandlerInterface;

final class SaveBillingSettingsHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly BillingSettingsRepository $settings,
    ) {
    }

    public function __invoke(SaveBillingSettings $command): void
    {
        $this->settings->current()->change($command->apiToken, $command->clientId, $command->clientSecret, $command->ids);
    }
}
