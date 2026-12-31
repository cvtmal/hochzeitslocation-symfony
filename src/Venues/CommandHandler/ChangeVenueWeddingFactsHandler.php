<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\ChangeVenueWeddingFacts;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\TermGroup;
use App\Venues\VenueEditing;
use App\Venues\VenueTermSet;

/**
 * The owner facts of #31 (S14). The curfew time is parsed as ContentReader does, `H:i`
 * with the date part meaningless. Wedding texts go to existing translations only; a locale
 * without a row has no summary yet, and the texts card creates rows.
 *
 * #83 (G2, P-8, P-10), checked before the first write: a number given sets its amenity tick
 * (corkageRappen → corkage, overnightRooms → overnight, parkingSpaces → parking); `parkingFree` true without the parking tick is refused
 * (VenueRuleViolation::parkingFreeWithoutParking()), and without the tick it is stored as NULL,
 * as `curfew_extendable` without a curfew; more than one `usage` code is refused
 * (VenueRuleViolation::moreThanOneUsage(), uk_venue_terms_venue_id_usage backs it).
 */
final class ChangeVenueWeddingFactsHandler implements CommandHandlerInterface
{
    public const array GROUPS = [
        TermGroup::Ceremony,
        TermGroup::Amenity,
        TermGroup::Dining,
        TermGroup::Usage,
        TermGroup::Language,
        TermGroup::TableShape,
        TermGroup::Rules,
        TermGroup::Service,
    ];

    public function __construct(
        private readonly VenueEditing $editing,
        private readonly VenueRepository $venues,
        private readonly VenueTermSet $terms,
    ) {
    }

    /**
     * @throws VenueRuleViolation
     */
    public function __invoke(ChangeVenueWeddingFacts $command): void
    {
        $codes = [];
        foreach (self::GROUPS as $group) {
            $codes[$group->value] = array_values(array_unique($command->terms[$group->value] ?? []));
        }
        if (\count($codes[TermGroup::Usage->value]) > 1) {
            throw VenueRuleViolation::moreThanOneUsage();
        }
        $ticks = ['corkage' => $command->corkageRappen, 'overnight' => $command->overnightRooms, 'parking' => $command->parkingSpaces];
        foreach ($ticks as $code => $number) {
            if (null !== $number && !\in_array($code, $codes[TermGroup::Amenity->value], true)) {
                $codes[TermGroup::Amenity->value][] = $code;
            }
        }
        $hasParking = \in_array('parking', $codes[TermGroup::Amenity->value], true);
        if (true === $command->parkingFree && !$hasParking) {
            throw VenueRuleViolation::parkingFreeWithoutParking();
        }

        $curfewAt = null;
        if (null !== $command->curfewAt) {
            $curfewAt = \DateTimeImmutable::createFromFormat('!H:i', $command->curfewAt);
            if (false === $curfewAt) {
                throw new \InvalidArgumentException(\sprintf('The curfew "%s" is not H:i.', $command->curfewAt));
            }
        }

        $venue = $this->editing->open($command->venueNumber, $command->loadedAt);
        $venue->changeStandingCapacity($command->capacityStanding);
        $venue->describePartyRules($command->party, $command->hasCurfew, $curfewAt, $command->curfewExtendable);
        $venue->describeOvernight($command->hotelNearbyKm);
        $venue->describeCatering($command->catering, $command->corkageRappen);
        $venue->changeOvernightRooms($command->overnightRooms);
        $venue->describeParking($command->parkingSpaces, $hasParking ? $command->parkingFree : null);

        $rows = $this->venues->translationsByLocale($venue);
        foreach ($command->texts as $locale => $text) {
            $row = $rows[$locale] ?? null;
            $row?->describeWedding($text['ambience'], $text['partyNote']);
            if (\array_key_exists('languagesOther', $text)) {
                $row?->changeLanguagesOther($text['languagesOther']);
            }
        }

        $this->terms->replace($venue, $codes, []);

        $this->editing->close($venue);
    }
}
