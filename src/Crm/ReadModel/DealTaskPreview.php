<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

/**
 * The first due deal tasks of a user, and how many there are in all.
 */
final readonly class DealTaskPreview
{
    /**
     * @param list<DealTaskRow> $rows
     */
    public function __construct(
        public array $rows,
        public int $total,
    ) {
    }
}
