<?php

declare(strict_types=1);

namespace App\Portal\Command;

use App\Portal\ValueObject\PartnerLinkState;

/**
 * The nightly link check's finding for one partner (#84, R-51). Not audited: the job writes it, no person.
 */
final readonly class RecordPartnerLinkCheck
{
    public function __construct(
        public string $id,
        public PartnerLinkState $state,
        public \DateTimeImmutable $checkedAt,
    ) {
    }
}
