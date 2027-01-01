<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\Entity\Deal;
use App\Crm\Repository\TaskRepository;
use App\Crm\ValueObject\RenewalWindow;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The one writer of a deal's term, with what hangs on a won deal's (S39): the open renewal task follows the end (a new
 * one moves its due date, none completes it), and the company's stage is derived again (N11). The activation and the
 * correction call it, and #129's roll will.
 *
 * The caller holds the row locks, company then deal (D11), and has checked the dates. The flush comes before the sync,
 * because that one is SQL.
 */
final readonly class ContractTermWriter
{
    public function __construct(
        private TaskRepository $tasks,
        private CompanyStageSync $stageSync,
        private EntityManagerInterface $em,
        private ClockInterface $clock,
    ) {
    }

    public function write(Deal $deal, ?\DateTimeImmutable $startOn, ?\DateTimeImmutable $endOn): void
    {
        $endChanged = $deal->contractEndOn()?->format('Y-m-d') !== $endOn?->format('Y-m-d');
        $deal->changeTerm($startOn, $endOn);
        if (!$deal->stage()->isWon()) {
            return;
        }

        if ($endChanged) {
            $this->followEnd($deal, $endOn);
        }
        $this->em->flush();
        $this->stageSync->syncCompany($deal->company()->id());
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
