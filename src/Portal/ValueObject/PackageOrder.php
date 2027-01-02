<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

use App\Venues\ValueObject\Package;

/**
 * The paid package an entry orders, with its price for the first year in Rappen and before VAT (#131); both are null
 * for Gratis. The screen that quotes the price, the mails, the events and the accept all take it from here, so they
 * cannot disagree.
 */
final readonly class PackageOrder
{
    private function __construct(
        public ?Package $package,
        public ?int $amountRappen,
    ) {
    }

    /**
     * What the entry flow quotes before the submit.
     *
     * @param \DateTimeImmutable|null $firstSubmittedAt the day that sets the price; `$now` until there is one
     */
    public static function of(?Package $wish, ?\DateTimeImmutable $firstSubmittedAt, \DateTimeImmutable $now): self
    {
        return null !== $wish && $wish->isPaid()
            ? new self($wish, PackagePrice::firstYear($wish, $firstSubmittedAt ?? $now))
            : new self(null, null);
    }

    /**
     * What an entry that was sent in ordered. A submission without a first day is from before the order screen, when a
     * package was only asked for, so it ordered nothing.
     */
    public static function placed(?Package $wish, ?\DateTimeImmutable $firstSubmittedAt): self
    {
        return null === $firstSubmittedAt ? new self(null, null) : self::of($wish, $firstSubmittedAt, $firstSubmittedAt);
    }

    /**
     * The first year's price in whole francs, for a text.
     */
    public function francs(): int
    {
        return intdiv($this->amountRappen ?? 0, 100);
    }

    /**
     * The price from the second year on in whole francs; null when the first year costs the same.
     */
    public function laterFrancs(): ?int
    {
        return null !== $this->package && null !== $this->amountRappen && PackagePrice::isFounding($this->package, $this->amountRappen)
            ? intdiv(PackagePrice::regular($this->package), 100)
            : null;
    }
}
