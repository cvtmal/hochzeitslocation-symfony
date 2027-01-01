<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

/**
 * An open task on a deal, as the dashboard shows it. `dueOn` is `YYYY-MM-DD`; `crm_task_due()` turns it into its pill.
 */
final readonly class DealTaskRow
{
    public function __construct(
        public string $title,
        public string $dueOn,
        public string $dealId,
        public string $dealName,
        public string $companyName,
    ) {
    }
}
