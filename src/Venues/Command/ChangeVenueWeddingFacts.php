<?php

declare(strict_types=1);

namespace App\Venues\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\PartyAllowed;

/**
 * The CMS card "Hochzeit" (#24, #31's owner facts): standing capacity, party rules, the wedding
 * texts per locale and the wedding term groups (ceremony, amenity, dining, usage, language, and
 * since #79 table_shape, rules, service). A group missing from `terms` is emptied. #79 adds
 * whether the curfew can be extended (kept only with $hasCurfew true) and the distance to the
 * nearest hotel.
 *
 * #83: the catering, the corkage in Rappen, the rooms to sleep in, the parking spaces and
 * whether parking is free. A number given sets its tick (amenity.corkage, .overnight, .parking);
 * `parkingFree` true needs the parking tick, and `usage` holds at most one code (the handler
 * refuses both). The seated capacity, the capacity note and the opening hours are gone.
 */
final readonly class ChangeVenueWeddingFacts implements AuditableCommand
{
    /**
     * @param list<string>                                                                          $changedFields
     * @param string|null                                                                           $curfewAt      `H:i`, only with $hasCurfew true
     * @param array<string, array{ambience: ?string, partyNote: ?string, languagesOther?: ?string}> $texts         locale → texts; without `languagesOther` (#96) the stored one stays
     * @param array<string, list<string>>                                                           $terms         TermGroup value → selected codes
     * @param string|null                                                                           $hotelNearbyKm decimal string ('2.5'), as the distances
     */
    public function __construct(
        public int $venueNumber,
        public string $loadedAt,
        public array $changedFields,
        public ?int $capacityStanding,
        public ?PartyAllowed $party,
        public ?bool $hasCurfew,
        public ?string $curfewAt,
        public array $texts,
        public array $terms,
        public ?bool $curfewExtendable,
        public ?string $hotelNearbyKm,
        public ?Catering $catering,
        public ?int $corkageRappen,
        public ?int $overnightRooms,
        public ?int $parkingSpaces,
        public ?bool $parkingFree,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('venue', (string) $this->venueNumber);
    }

    public function auditSummary(): array
    {
        return ['changed' => $this->changedFields];
    }
}
