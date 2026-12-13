<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\ChangeVenueOffer;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\Repository\VenueRepository;
use App\Venues\VenueEditing;

/**
 * The offer of #79. A period whose first day is after its last is VenueRuleViolation::offerPeriod()
 * (chk_venues_offer_period backs it). Texts go to existing translations only, as the wedding texts do;
 * the texts card creates rows. The offer shows on the profile only, so no listing is purged.
 */
final class ChangeVenueOfferHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueEditing $editing,
        private readonly VenueRepository $venues,
    ) {
    }

    public function __invoke(ChangeVenueOffer $command): void
    {
        $venue = $this->editing->open($command->venueNumber, $command->loadedAt);

        $from = self::day($command->from);
        $until = self::day($command->until);
        if (null !== $from && null !== $until && $from > $until) {
            throw VenueRuleViolation::offerPeriod();
        }
        $venue->changeOfferPeriod($from, $until);

        $rows = $this->venues->translationsByLocale($venue);
        foreach ($command->texts as $locale => $text) {
            ($rows[$locale] ?? null)?->describeOffer($text);
        }

        $this->editing->close($venue, purgeListings: false);
    }

    private static function day(?string $day): ?\DateTimeImmutable
    {
        if (null === $day) {
            return null;
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);
        if (false === $parsed || $parsed->format('Y-m-d') !== $day) {
            throw new \InvalidArgumentException(\sprintf('The day "%s" is not Y-m-d.', $day));
        }

        return $parsed;
    }
}
