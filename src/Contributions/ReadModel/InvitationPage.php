<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

final readonly class InvitationPage
{
    /**
     * @param list<InvitationRow> $rows
     */
    public function __construct(
        public array $rows,
        public int $total,
        public int $page,
        public int $perPage,
        public int $lastPage,
    ) {
    }
}
