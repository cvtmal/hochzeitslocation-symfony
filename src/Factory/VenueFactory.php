<?php

declare(strict_types=1);

namespace App\Factory;

use App\Geo\Entity\Canton;
use App\Geo\Entity\Town;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueStatus;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

use function Zenstruck\Foundry\Persistence\repository;

/**
 * Needs imported towns (app:geo:import-towns): without a `town` attribute it picks a random
 * one and takes zip, lat and lng from it; `withoutLocation()` makes a venue with none of
 * them. The name is fictional; uniqueness is not required (the slug on VenueTranslation is
 * unique per locale).
 *
 * @extends PersistentObjectFactory<Venue>
 */
final class VenueFactory extends PersistentObjectFactory
{
    private const NAME_PREFIXES = ['Landgut', 'Seehaus', 'Gasthof', 'Schlossgut', 'Waldhaus', 'Villa', 'Remise', 'Gutshof'];

    public static function class(): string
    {
        return Venue::class;
    }

    public function withContact(): self
    {
        return $this->afterInstantiate(static fn (Venue $venue) => $venue->changeContact(
            '+4144'.self::faker()->numerify('#######'),
            'info@'.self::faker()->unique()->domainWord().'.example.ch',
            'https://'.self::faker()->domainWord().'.example.ch',
            self::faker()->name(),
        ));
    }

    public function withDistances(): self
    {
        return $this->afterInstantiate(static fn (Venue $venue) => $venue->changeDistances(
            (string) self::faker()->randomFloat(1, 0.1, 15),
            $venue->town()?->name(),
            (string) self::faker()->randomFloat(1, 0.5, 40),
            null,
            (string) self::faker()->randomFloat(1, 5, 150),
            null,
        ));
    }

    /**
     * A venue with no address (#21), optionally with the canton its source named.
     */
    public function withoutLocation(?Canton $canton = null): self
    {
        return $this->with(['town' => null, 'zip' => null, 'street' => null, 'lat' => null, 'lng' => null, 'canton' => $canton]);
    }

    public function withRoomFacts(int $roomCount, ?int $largestRoomM2): self
    {
        return $this->afterInstantiate(static fn (Venue $venue) => $venue->summariseRooms($roomCount, $largestRoomM2));
    }

    /**
     * Who caters and the corkage in francs (#83). The tick amenity.corkage is a term: add it with VenueTermFactory.
     * Without this state both are unknown.
     */
    public function withCatering(Catering $catering = Catering::InHouseOrOwn, ?int $corkageFrancs = null): self
    {
        return $this->afterInstantiate(static fn (Venue $venue) => $venue->describeCatering($catering, null === $corkageFrancs ? null : $corkageFrancs * 100));
    }

    /**
     * Rooms to sleep in at the venue (#83); the tick amenity.overnight is a term. Without this state the number is unknown.
     */
    public function withOvernightRooms(int $rooms = 12): self
    {
        return $this->afterInstantiate(static fn (Venue $venue) => $venue->changeOvernightRooms($rooms));
    }

    /**
     * Parking spaces and whether they are free (#83); the tick amenity.parking is a term. Without this state both are
     * unknown.
     */
    public function withParking(int $spaces = 40, ?bool $free = true): self
    {
        return $this->afterInstantiate(static fn (Venue $venue) => $venue->describeParking($spaces, $free));
    }

    /**
     * The Haupt-Art a published venue needs (#59). Without this state a venue has none, like a draft.
     */
    public function mainKind(VenueKind $kind = VenueKind::Hall): self
    {
        return $this->afterInstantiate(static fn (Venue $venue) => $venue->changeMainKind($kind));
    }

    /**
     * The package the venue bought (#65). Without this state a venue is Gratis, like every new one.
     */
    public function package(Package $package): self
    {
        return $this->afterInstantiate(static fn (Venue $venue) => $venue->changePackage($package, $venue->award()));
    }

    /**
     * The award staff gave the venue (#65), which says nothing about its package. Without this state it has none.
     */
    public function award(?Award $award): self
    {
        return $this->afterInstantiate(static fn (Venue $venue) => $venue->changePackage($venue->package(), $award, $venue->packageGranted()));
    }

    /**
     * A paid package the venue was given, not sold (issue #23): it shows and ranks like a bought one.
     */
    public function grantedPackage(Package $package = Package::Premium): self
    {
        return $this->afterInstantiate(static fn (Venue $venue) => $venue->changePackage($package, $venue->award(), granted: true));
    }

    /**
     * Saalmiete CHF 50'000–120'000 and a menu price (#70), which sets the Preisniveau. Without this state a venue has
     * no prices.
     */
    public function withPrices(int $menuFromFrancs = 95): self
    {
        return $this->afterInstantiate(static fn (Venue $venue) => $venue->changePrices(50_000_00, 120_000_00, $menuFromFrancs * 100, null, null, null));
    }

    /**
     * Firmenname and Rechnungsadresse (#79): internal billing details, never on the profile.
     */
    public function withBilling(): self
    {
        return $this->afterInstantiate(static fn (Venue $venue) => $venue->changeBilling(
            $venue->name().' AG',
            implode("\n", array_filter([$venue->name().' AG', 'Postfach', trim(($venue->zip() ?? '').' '.($venue->town()?->name() ?? ''))], static fn (string $line): bool => '' !== $line)),
        ));
    }

    /**
     * An offer period (#79) open at the start and running until $until ('Y-m-d'; null = open-ended). The offer
     * text is the translation's: VenueTranslation::describeOffer().
     */
    public function withOffer(?string $until = null): self
    {
        $end = null === $until ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $until);
        if (false === $end) {
            throw new \InvalidArgumentException(\sprintf('The day "%s" is not Y-m-d.', $until));
        }

        return $this->afterInstantiate(static fn (Venue $venue) => $venue->changeOfferPeriod(null, $end));
    }

    /**
     * A hotel 1.5 km away (#79). Without this state the distance is unknown.
     */
    public function withHotelNearby(string $km = '1.5'): self
    {
        return $this->afterInstantiate(static fn (Venue $venue) => $venue->describeOvernight($km));
    }

    protected function initialize(): static
    {
        return $this->beforeInstantiate(static function (array $attributes): array {
            // `??` below would replace an explicit null, which is withoutLocation().
            if (\array_key_exists('town', $attributes) && null === $attributes['town']) {
                return $attributes;
            }

            $town = $attributes['town'] ?? repository(Town::class)->random();
            \assert($town instanceof Town);

            return [
                'town' => $town,
                'zip' => $attributes['zip'] ?? $town->zip(),
                'lat' => $attributes['lat'] ?? $town->lat(),
                'lng' => $attributes['lng'] ?? $town->lng(),
            ] + $attributes;
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'name' => self::faker()->randomElement(self::NAME_PREFIXES).' '.self::faker()->lastName(),
            'status' => VenueStatus::Published,
            'capacityMax' => 120,
            'capacityMin' => null,
            'street' => self::faker()->streetAddress(),
        ];
    }
}
