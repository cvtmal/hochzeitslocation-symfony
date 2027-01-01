<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

/**
 * The first open deals of a dashboard list, and how many there are in all.
 */
final readonly class OpenDealPreview
{
    /**
     * @param list<OpenDealRow> $rows
     */
    public function __construct(
        public array $rows,
        public int $total,
    ) {
    }
}
