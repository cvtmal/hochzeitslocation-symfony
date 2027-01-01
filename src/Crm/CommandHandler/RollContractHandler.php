<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Crm\CarriedPackage;
use App\Crm\Command\RollContract;
use App\Crm\ContractTermWriter;
use App\Crm\Entity\Deal;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\DealRepository;
use App\Crm\Repository\RenewalRepository;
use App\Crm\Repository\TaskRepository;
use App\Crm\ValueObject\ContractPeriod;
use App\Crm\ValueObject\TaskDueDate;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

/**
 * The one change the system makes at night on its own (S36): the term, as many lengths on as it takes to end after today,
 * so a missed night or an old contract needs one run. Under the locks, company then deal (D11), the rule is checked again,
 * because `app:crm:roll-contracts` read its ids without one.
 *
 * It writes no price and no package: both stay the deal's (D-086), and the price of the next term is on the notice. It
 * writes no task, since the invoice's came with the notice and the next reminder comes from `app:crm:renewal-tasks`, for
 * which a done one gives up its mark here; an open one follows the end in `ContractTermWriter`. `crm_renewals` keeps the
 * rows of the terms before.
 */
final class RollContractHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly RenewalRepository $renewals,
        private readonly TaskRepository $tasks,
        private readonly ContractTermWriter $term,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(RollContract $command): bool
    {
        $this->companies->lock($this->deals->companyIdOf($command->dealId));
        $deal = $this->deals->lock($command->dealId);
        $now = $this->clock->now();
        $today = TaskDueDate::today($now);
        $start = $deal->contractStartOn();
        $end = $deal->contractEndOn();
        if (null === $end || !$this->rolls($deal, $end, $today)) {
            return false;
        }

        do {
            $next = ContractPeriod::next($start, $end);
            $start = $next->start;
            $end = $next->end;
        } while ($end->format('Y-m-d') <= $today);

        $reminder = $this->tasks->renewalOf($deal->id());
        if (true === $reminder?->isDone()) {
            $reminder->endRenewal($now);
        }
        $this->term->write($deal, $start, $end);

        return true;
    }

    /**
     * The rule of `RenewalsQuery::toRoll()` on the locked rows.
     */
    private function rolls(Deal $deal, \DateTimeImmutable $end, string $today): bool
    {
        return $deal->stage()->isWon()
            && $end->format('Y-m-d') <= $today
            && CarriedPackage::of($deal)
            && !$this->deals->isRenewed($deal->id())
            && null === $this->renewals->of($deal->id(), $end)?->cancelledAt();
    }
}
