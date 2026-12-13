<?php

declare(strict_types=1);

namespace App\Seo;

use App\Seo\ValueObject\VenueFacts;
use App\Shared\Twig\SwissFormatExtension;
use App\Venues\ReadModel\DetailPrices;
use App\Venues\ReadModel\DetailWeddingPackage;
use App\Venues\ValueObject\PriceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * SEO-2: the venue node. Its type follows the data: Google requires `address` for LocalBusiness,
 * so a venue without ZIP and town is a plain EventVenue. Missing facts are left out, never
 * filled. `telephone` stays out on purpose: JSON-LD is page HTML and DP-11 keeps the number out
 * of it. `email` stays out per SEO-2. There is no rating: Google's rating never goes here (Search
 * review-snippet rules forbid marking up ratings taken from another site, #53).
 *
 * Prices (#77): `priceRange` and `makesOffer` go on the LocalBusiness node only, because schema.org
 * domains them to LocalBusiness and Organization; an EventVenue-only node gets neither. Both come
 * from the facts as the venue's package cut them, so this class never looks at the package.
 */
final class VenueJsonLd
{
    private const int MAX_IMAGES = 3;
    /** Google's limit for `priceRange`; the stored price caps keep the German text below 70. */
    private const int MAX_PRICE_RANGE = 100;
    private const string CURRENCY = 'CHF';

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly SwissFormatExtension $format,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(VenueFacts $facts): array
    {
        $business = $facts->hasPostalAddress();

        return self::withoutEmpty([
            '@context' => 'https://schema.org',
            '@type' => $business ? ['EventVenue', 'LocalBusiness'] : 'EventVenue',
            '@id' => $facts->url.'#venue',
            'name' => $facts->name,
            'url' => $facts->url,
            'description' => $facts->description,
            'address' => $business ? $this->address($facts) : null,
            'containedInPlace' => $business ? null : $this->canton($facts),
            'geo' => self::geo($facts),
            'maximumAttendeeCapacity' => $facts->capacityMax,
            'image' => \array_slice($facts->imageUrls, 0, self::MAX_IMAGES),
            'sameAs' => $facts->sameAs,
            'priceRange' => $business ? $this->priceRange($facts->prices) : null,
            'makesOffer' => $business ? $this->offers($facts->weddingPackages) : null,
        ]);
    }

    /**
     * "Menü ab CHF 145 pro Person, Saalmiete CHF 1'500–4'000" from the parts present. The minimum
     * spend alone is no price range, so without menu and room rent there is none.
     */
    private function priceRange(?DetailPrices $prices): ?string
    {
        if (null === $prices) {
            return null;
        }
        $parts = [];
        if (null !== $prices->menuFrom) {
            $parts[] = $this->translator->trans('venue.price_range.menu', ['amount' => $this->format->number($prices->menuFrom)], 'seo');
        }
        if (null !== $prices->roomRentFrom) {
            $parts[] = null === $prices->roomRentTo
                ? $this->translator->trans('venue.price_range.room_rent_from', ['from' => $this->format->number($prices->roomRentFrom)], 'seo')
                : $this->translator->trans('venue.price_range.room_rent', ['from' => $this->format->number($prices->roomRentFrom), 'to' => $this->format->number($prices->roomRentTo)], 'seo');
        }
        $range = implode(', ', $parts);

        return mb_strlen($range) <= self::MAX_PRICE_RANGE ? $range : null;
    }

    /**
     * One `Offer` per wedding package shown on the page, in position order. `price` is in whole
     * francs; a price per guest also gets a `UnitPriceSpecification` that names the unit.
     *
     * @param list<DetailWeddingPackage> $packages
     *
     * @return list<array<string, mixed>>
     */
    private function offers(array $packages): array
    {
        return array_map(fn (DetailWeddingPackage $package): array => self::withoutEmpty([
            '@type' => 'Offer',
            'name' => $package->title,
            'price' => $package->price,
            'priceCurrency' => self::CURRENCY,
            'description' => $package->content,
            'eligibleQuantity' => null === $package->minGuests ? null : ['@type' => 'QuantitativeValue', 'minValue' => $package->minGuests],
            'priceSpecification' => PriceUnit::PerGuest === $package->unit ? [
                '@type' => 'UnitPriceSpecification',
                'price' => $package->price,
                'priceCurrency' => self::CURRENCY,
                'unitText' => $package->unit->trans($this->translator),
            ] : null,
        ]), $packages);
    }

    /**
     * @return array<string, mixed>
     */
    private function address(VenueFacts $facts): array
    {
        return self::withoutEmpty([
            '@type' => 'PostalAddress',
            'streetAddress' => $facts->street,
            'postalCode' => $facts->zip,
            'addressLocality' => $facts->town,
            'addressRegion' => $facts->canton?->trans($this->translator),
            'addressCountry' => $facts->canton?->countryCode() ?? 'CH',
        ]);
    }

    /**
     * @return array<string, string>|null
     */
    private function canton(VenueFacts $facts): ?array
    {
        if (null === $facts->canton) {
            return null;
        }

        return [
            '@type' => 'AdministrativeArea',
            'name' => $this->translator->trans('venue.canton_area', ['canton' => $facts->canton->trans($this->translator), 'canton_code' => $facts->canton->value], 'seo'),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function geo(VenueFacts $facts): ?array
    {
        if (!$facts->hasCoordinates()) {
            return null;
        }

        return ['@type' => 'GeoCoordinates', 'latitude' => $facts->lat, 'longitude' => $facts->lng];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function withoutEmpty(array $data): array
    {
        return array_filter($data, static fn (mixed $value): bool => !\in_array($value, [null, '', []], true));
    }
}
