<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\Entity\Deal;
use App\Crm\Entity\Renewal;
use App\Crm\Repository\RenewalRepository;
use App\Crm\Repository\TaskRepository;
use App\Crm\ValueObject\RenewalWindow;
use App\Shared\Uid\EntityId;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The one writer of a deal's term, with what hangs on a won deal's (S39): the open renewal task follows the end (a new
 * one moves its due date, none completes it), a recorded cancellation goes along to the corrected end, and the company's
 * stage is derived again (N11). The activation, the correction and the roll call it; the roll never meets a cancelled
 * term.
 *
 * The caller holds the row locks, company then deal (D11), and has checked the dates. The flush comes before the sync,
 * because that one is SQL.
 */
final readonly class ContractTermWriter
{
    public function __construct(
        private TaskRepository $tasks,
        private RenewalRepository $renewals,
        private CompanyStageSync $stageSync,
        private EntityManagerInterface $em,
        private ClockInterface $clock,
    ) {
    }

    public function write(Deal $deal, ?\DateTimeImmutable $startOn, ?\DateTimeImmutable $endOn): void
    {
        $oldEndOn = $deal->contractEndOn();
        $endChanged = $oldEndOn?->format('Y-m-d') !== $endOn?->format('Y-m-d');
        $deal->changeTerm($startOn, $endOn);
        if (!$deal->stage()->isWon()) {
            return;
        }

        if ($endChanged) {
            $this->followEnd($deal, $endOn);
            if (null !== $oldEndOn && null !== $endOn) {
                $this->keepCancellation($deal, $oldEndOn, $endOn);
            }
        }
        $this->em->flush();
        $this->stageSync->syncCompany($deal->company()->id());
    }

    /**
     * A corrected date takes no cancellation back (D-087): without this the night would roll a contract that was
     * cancelled. The row of the old end stays as it is.
     */
    private function keepCancellation(Deal $deal, \DateTimeImmutable $oldEndOn, \DateTimeImmutable $endOn): void
    {
        $old = $this->renewals->of($deal->id(), $oldEndOn);
        $at = $old?->cancelledAt();
        $by = $old?->cancelledBy();
        if (null === $at || null === $by) {
            return;
        }

        $renewal = $this->renewals->of($deal->id(), $endOn);
        if (null === $renewal) {
            $renewal = new Renewal(EntityId::generate(), $deal, $endOn);
            $this->renewals->add($renewal);
        }
        $renewal->cancel($at, $by);
        $this->tasks->openDowngradeOf($deal->id())?->moveDueTo($endOn, $this->clock->now());
    }

    private function followEnd(Deal $deal, ?\DateTimeImmutable $endOn): void
    {
        $task = $this->tasks->renewalOf($deal->id());
        if (null === $task || $task->isDone()) {
            return;
        }

        $now = $this->clock->now();
        if (null === $endOn) {
            $task->complete($now);
        } else {
            $task->moveDueTo(RenewalWindow::taskDueOn($endOn, $now), $now);
        }
    }
}
