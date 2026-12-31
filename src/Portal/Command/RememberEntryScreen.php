<?php

declare(strict_types=1);

namespace App\Portal\Command;

use App\Portal\ValueObject\EntryScreen;

/**
 * The screen an entry goes on with once its location exists (#97); null forgets it.
 */
final readonly class RememberEntryScreen
{
    public function __construct(
        public int $venueNumber,
        public ?EntryScreen $screen,
    ) {
    }
}
