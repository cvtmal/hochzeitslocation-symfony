<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Crm\Command\MoveDealStage;
use App\Crm\CompanyStageSync;
use App\Crm\DealStageMove;
use App\Crm\Exception\DealNeedsWinning;
use App\Crm\Exception\LostReasonRequired;
use App\Crm\Exception\StaleProperty;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\DealRepository;
use App\Crm\Repository\DealStageRepository;
use App\Crm\Repository\TaskRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Under the locks, company then deal (D11): the same target is a no-op, another stage than the expected one is stale
 * (D17-b), lost needs a reason (N9); from any phase to any other (S37) but won, which only `WinDeal` reaches (S39).
 * Going back from won or lost clears `closedAt` and the reason. `DealStageMove` writes the move and its timeline entry.
 *
 * A deal that leaves won has nothing to renew and nothing to invoice: its open reminder and its open task to invoice the
 * next term are done with it. The open task «Rechnung stellen» is removed, because a deal has one ever
 * (`uk_crm_tasks_invoice`) and needs a new one when it is won again. «Paket zurückstufen» stays: the Eintrag still
 * carries a package that ends.
 */
final class MoveDealStageHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly DealStageRepository $stages,
        private readonly TaskRepository $tasks,
        private readonly DealStageMove $stageMove,
        private readonly CompanyStageSync $stageSync,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(MoveDealStage $command): void
    {
        $companyId = $this->deals->companyIdOf($command->dealId);
        $this->companies->lock($companyId);
        $deal = $this->deals->lock($command->dealId);
        $from = $deal->stage();

        if ($command->stage === $from->code()) {
            return;
        }
        if ($command->expected !== $from->code()) {
            throw StaleProperty::forField('stage');
        }
        $target = $this->stages->get($command->stage);
        if ($target->isWon()) {
            throw DealNeedsWinning::forDeal($deal->id());
        }
        if ($target->isLost() && null === $command->lostReason) {
            throw LostReasonRequired::forDeal($deal->id());
        }

        $now = $this->clock->now();
        $this->stageMove->move($deal, $target, $command->lostReason, $command->actingUserId, $now);

        if ($from->isWon()) {
            $this->settleTasks($deal->id(), $now);
        }

        $this->em->flush();
        $this->stageSync->afterDealChange($companyId, $from->isWon());
    }

    private function settleTasks(string $dealId, \DateTimeImmutable $now): void
    {
        $reminder = $this->tasks->renewalOf($dealId);
        if (null !== $reminder && !$reminder->isDone()) {
            $reminder->complete($now);
        }
        $this->tasks->openRenewalInvoiceOf($dealId)?->complete($now);

        $invoice = $this->tasks->invoiceOf($dealId);
        if (null !== $invoice && !$invoice->isDone()) {
            $this->em->remove($invoice);
        }
    }
}
