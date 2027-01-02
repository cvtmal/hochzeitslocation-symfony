<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Crm\Command\CreateDeal;
use App\Crm\DealName;
use App\Crm\Entity\Deal;
use App\Crm\Entity\DealStage;
use App\Crm\Exception\CompanyHasNoVenue;
use App\Crm\Exception\PackageNotForSale;
use App\Crm\OwnerResolver;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\DealRepository;
use App\Crm\Repository\DealStageRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

/**
 * The dialog offers only Locations with an Eintrag and the paid packages; the handler holds both rules, the Eintrag's
 * under the Location's lock.
 */
final class CreateDealHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly DealStageRepository $stages,
        private readonly OwnerResolver $owners,
        private readonly ClockInterface $clock,
        private readonly DealName $names,
    ) {
    }

    public function __invoke(CreateDeal $command): void
    {
        $company = $this->companies->lock($command->companyId);
        if (null !== $command->package && !$command->package->isPaid()) {
            throw PackageNotForSale::forPackage($command->package);
        }
        $venue = $company->venue() ?? throw CompanyHasNoVenue::forCompany($company->id());

        $starter = null === $command->starterId ? null : $this->owners->resolve($command->starterId);

        $this->deals->add(new Deal(
            $command->id,
            $this->names->of($command->package, $this->clock->now()),
            $company,
            $this->stages->get(DealStage::NEW),
            $venue,
            $command->package,
            $command->amountRappen,
            owner: $starter,
            startedBy: $starter,
            nameGenerated: true,
        ));
    }
}
