<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Crm\Command\ActivateDealPackage;
use App\Crm\ContractTermWriter;
use App\Crm\Entity\Company;
use App\Crm\Entity\Deal;
use App\Crm\Exception\DealNotWaiting;
use App\Crm\Exception\StaleProperty;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\DealRepository;
use App\Crm\ValueObject\ContractPeriod;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\ChangeVenuePackage;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Under the locks, company then deal, with the venue's last in `ChangeVenuePackage` (D11). The dispatch is unstamped on
 * purpose, like `CreateVenueHandler`'s: both commands commit together, or neither, and the venue's stamped purges wait
 * for the end of this root dispatch, so they run after the commit (D19).
 *
 * The venue gets the deal's package and keeps its award (D6). A deal sells, so the package is a bought one
 * (`granted: false`), also on a venue that had the same one granted (S39).
 *
 * It answers nothing about an invoice, and no caller fires `VenueEvents::paidPackageSet()`: winning the deal has written
 * the task «Rechnung stellen» already (R-127).
 */
final class ActivateDealPackageHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly ContractTermWriter $term,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(ActivateDealPackage $command): void
    {
        $companyId = $this->deals->companyIdOf($command->dealId);
        $company = $this->companies->lock($companyId);
        $deal = $this->deals->lock($command->dealId);
        $period = ContractPeriod::ofMonths($command->startOn, $command->months);

        $venue = $deal->venue();
        $package = $deal->package();
        if (null === $venue || null === $package || !self::waits($deal, $company, $venue, $package)) {
            throw DealNotWaiting::forDeal($deal->id());
        }
        if ($command->expected !== $venue->package()) {
            throw StaleProperty::forField('package');
        }

        $this->commandBus->dispatch(new ChangeVenuePackage($venue->number(), $package, $venue->award(), granted: false));
        $this->term->write($deal, $period->start, $period->end);
    }

    /**
     * The waiting rule (S39) on the locked rows.
     */
    private static function waits(Deal $deal, Company $company, Venue $venue, Package $package): bool
    {
        return $deal->stage()->isWon()
            && null === $deal->contractEndOn()
            && $company->venue()?->id() === $venue->id()
            && ($package !== $venue->package() || $venue->packageGranted());
    }
}
