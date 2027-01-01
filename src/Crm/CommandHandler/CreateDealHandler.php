<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Crm\Command\CreateDeal;
use App\Crm\Entity\Deal;
use App\Crm\Entity\DealStage;
use App\Crm\Exception\CompanyHasNoVenue;
use App\Crm\Exception\PackageNotForSale;
use App\Crm\OwnerResolver;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\DealRepository;
use App\Crm\Repository\DealStageRepository;
use App\Crm\ValueObject\TaskDueDate;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Translation\EnabledLocale;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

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
        private readonly TranslatorInterface $translator,
        private readonly EnabledLocale $locales,
    ) {
    }

    public function __invoke(CreateDeal $command): void
    {
        $company = $this->companies->lock($command->companyId);
        if (!$command->package->isPaid()) {
            throw PackageNotForSale::forPackage($command->package);
        }
        $venue = $company->venue() ?? throw CompanyHasNoVenue::forCompany($company->id());

        $locale = $this->locales->default();
        $name = $this->translator->trans('deal.start.name', [
            'package' => $command->package->trans($this->translator, $locale),
            // The year goes in as text: as a number the catalogue's ICU would group it, 2'027.
            'year' => substr(TaskDueDate::today($this->clock->now()), 0, 4),
        ], 'crm', $locale);

        $this->deals->add(new Deal(
            $command->id,
            $name,
            $company,
            $this->stages->get(DealStage::NEW),
            $venue,
            $command->package,
            $command->amountRappen,
            owner: $this->owners->resolve($command->ownerId),
        ));
    }
}
