<?php

declare(strict_types=1);

namespace App\Billing\CommandHandler;

use App\Billing\Command\SaveBillingSettings;
use App\Billing\Entity\BillingSettings;
use App\Billing\Repository\BillingSettingsRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Doctrine\ORM\EntityManagerInterface;

final class SaveBillingSettingsHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly BillingSettingsRepository $settings,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function __invoke(SaveBillingSettings $command): void
    {
        $settings = $this->settings->find(BillingSettings::SYSTEM);
        if (null === $settings) {
            $settings = new BillingSettings();
            $this->em->persist($settings);
        }

        $settings->change($command->apiToken, $command->ids);
    }
}
