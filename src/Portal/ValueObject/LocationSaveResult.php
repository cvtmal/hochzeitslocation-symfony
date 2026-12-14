<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

/**
 * What one save of the manager's page did (#86): the cards whose command went through, the card that was refused
 * (invalid input, a handler's refusal, or a stale token), and the touched cards that were not tried because the
 * save stopped before them. Every list is in page order. Untouched cards appear in none of them.
 */
final readonly class LocationSaveResult
{
    /**
     * @param list<LocationCard> $saved
     * @param list<LocationCard> $failed  the cards that carry an error
     * @param list<LocationCard> $skipped touched cards that were not tried
     * @param bool               $stale   the save stopped at a card another write had outdated (409)
     */
    public function __construct(
        public array $saved,
        public array $failed,
        public array $skipped = [],
        public bool $stale = false,
    ) {
    }

    public function isComplete(): bool
    {
        return [] === $this->failed && [] === $this->skipped && !$this->stale;
    }

    /**
     * The touched cards that were not saved, in page order: the page re-renders them with their input.
     *
     * @return list<LocationCard>
     */
    public function notSaved(): array
    {
        return array_values(array_filter(
            LocationCard::cases(),
            fn (LocationCard $card): bool => \in_array($card, $this->failed, true) || \in_array($card, $this->skipped, true),
        ));
    }
}
