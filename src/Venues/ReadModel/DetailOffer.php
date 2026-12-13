<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

/**
 * The venue's offer on its profile (#79, D12), e.g. «Nov.–März −20 %»: the text in the page's locale (or the
 * default's) and its period, each end open when NULL. VenueDetailQuery passes it only from Standard, with a text,
 * and while `until` has not passed.
 */
final readonly class DetailOffer
{
    public function __construct(
        public string $text,
        public ?\DateTimeImmutable $from,
        public ?\DateTimeImmutable $until,
    ) {
    }
}
