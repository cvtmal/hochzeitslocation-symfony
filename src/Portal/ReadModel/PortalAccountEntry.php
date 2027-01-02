<?php

declare(strict_types=1);

namespace App\Portal\ReadModel;

use App\Portal\ValueObject\EntryScreen;
use App\Portal\ValueObject\PortalAccountState;
use App\Venues\ValueObject\Package;

/**
 * One line of an account in the staff list: a Location, a draft (no number yet), or only a state.
 */
final readonly class PortalAccountEntry
{
    public function __construct(
        public PortalAccountState $state,
        public ?int $number = null,
        public ?string $name = null,
        public ?EntryScreen $screen = null,
        public ?Package $package = null,
    ) {
    }
}
