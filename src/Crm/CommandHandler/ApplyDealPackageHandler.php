<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Crm\Command\ApplyDealPackage;
use App\Crm\Exception\DealPackageNotApplicable;
use App\Crm\Exception\StaleProperty;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\DealRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\ChangeVenuePackage;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * Under the locks, company then deal, with the venue's last in `ChangeVenuePackage` (D11). The dispatch is unstamped on
 * purpose, like `CreateVenueHandler`'s: both commands commit together, or neither, and the venue's stamped purges wait
 * for the end of this root dispatch, so they run after the commit (D19).
 *
 * The venue gets the deal's package and keeps its award (D6). A deal sells, so the package is a bought one
 * (`granted: false`), also on a venue whose package was granted (issue #23).
 */
final class ApplyDealPackageHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    /**
     * @return bool whether the venue's package changed to a paid one: the caller then fires `PaidPackageSet`
     */
    public function __invoke(ApplyDealPackage $command): bool
    {
        $companyId = $this->deals->companyIdOf($command->dealId);
        $company = $this->companies->lock($companyId);
        $deal = $this->deals->lock($command->dealId);

        $venue = $deal->venue();
        $package = $deal->package();
        if (null === $venue || null === $package || !$deal->stage()->isWon()) {
            throw DealPackageNotApplicable::forDeal($deal->id());
        }
        if ($package === $venue->package() || $company->venue()?->id() !== $venue->id()) {
            throw DealPackageNotApplicable::forDeal($deal->id());
        }
        if ($command->expected !== $venue->package()) {
            throw StaleProperty::forField('package');
        }

        $envelope = $this->commandBus->dispatch(new ChangeVenuePackage($venue->number(), $package, $venue->award(), granted: false));

        return true === $envelope->last(HandledStamp::class)?->getResult();
    }
}
