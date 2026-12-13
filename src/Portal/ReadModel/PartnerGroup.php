<?php

declare(strict_types=1);

namespace App\Portal\ReadModel;

use App\Portal\ValueObject\PartnerCategory;

/**
 * One category on `/partner` (#84) with its approved partners, by name; never empty.
 */
final readonly class PartnerGroup
{
    /**
     * @param list<PartnerCard> $cards
     */
    public function __construct(
        public PartnerCategory $category,
        public array $cards,
    ) {
    }
}
