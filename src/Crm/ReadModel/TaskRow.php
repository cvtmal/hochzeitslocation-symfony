<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Crm\ValueObject\TaskKind;

/**
 * A task on the task list or a record's Aufgaben card. `dueOn` is `YYYY-MM-DD`; `crm_task_due()` turns it into its pill.
 * A task without an `assigneeName` is everybody's. `invoiceDraftId` is the deal's newest draft invoice, only on an open
 * task «Rechnung stellen».
 */
final readonly class TaskRow
{
    public function __construct(
        public string $id,
        public string $title,
        public string $dueOn,
        public bool $done,
        public ?string $assigneeName,
        public ?string $companyId,
        public ?string $companyName,
        public ?string $dealId,
        public ?string $dealCompanyName,
        public ?TaskKind $kind,
        public ?string $invoiceDraftId,
    ) {
    }

    public function hasObject(): bool
    {
        return null !== $this->companyId || null !== $this->dealId;
    }

    /**
     * Whether the task waits for an invoice of its deal, the first one (S39) or the one of a renewal (S41). A task with a
     * kind always has a deal (chk_crm_tasks_kind).
     */
    public function asksForInvoice(): bool
    {
        return !$this->done && \in_array($this->kind, [TaskKind::Invoice, TaskKind::RenewalInvoice], true);
    }
}
