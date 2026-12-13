<?php

declare(strict_types=1);

namespace App\Tests\Integration\Seo;

use App\Geo\ValueObject\Canton;
use App\Seo\ValueObject\VenueFacts;
use App\Seo\VenueJsonLd;
use App\Venues\ReadModel\DetailPrices;
use App\Venues\ReadModel\DetailWeddingPackage;
use App\Venues\ValueObject\PriceUnit;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class VenueJsonLdTest extends KernelTestCase
{
    public function test_a_full_address_is_a_local_business(): void
    {
        $data = $this->build($this->facts(street: 'Seestrasse 1', zip: '8712', town: 'Stäfa', canton: Canton::ZH, lat: 47.2, lng: 8.7));

        self::assertSame(['EventVenue', 'LocalBusiness'], $data['@type']);
        self::assertSame('https://example.ch/v#venue', $data['@id']);
        self::assertSame('Schloss Au', $data['name']);
        self::assertSame('https://example.ch/v', $data['url']);
        self::assertSame('Ein Schloss.', $data['description']);
        self::assertSame(120, $data['maximumAttendeeCapacity']);
        self::assertSame([
            '@type' => 'PostalAddress',
            'streetAddress' => 'Seestrasse 1',
            'postalCode' => '8712',
            'addressLocality' => 'Stäfa',
            'addressRegion' => 'Zürich',
            'addressCountry' => 'CH',
        ], $data['address']);
        self::assertSame(['@type' => 'GeoCoordinates', 'latitude' => 47.2, 'longitude' => 8.7], $data['geo']);
        self::assertArrayNotHasKey('containedInPlace', $data);
        // No rating key: #53 retired our own rating, and Google's never goes into JSON-LD.
        self::assertSame(['@context', '@type', '@id', 'name', 'url', 'description', 'address', 'geo', 'maximumAttendeeCapacity'], array_keys($data));
    }

    public function test_zip_and_town_without_a_street_stay_a_local_business(): void
    {
        $data = $this->build($this->facts(zip: '8712', town: 'Stäfa'));

        self::assertSame(['EventVenue', 'LocalBusiness'], $data['@type']);
        self::assertSame(['@type' => 'PostalAddress', 'postalCode' => '8712', 'addressLocality' => 'Stäfa', 'addressCountry' => 'CH'], $data['address']);
        self::assertArrayNotHasKey('geo', $data);
    }

    public function test_a_town_without_a_zip_is_no_address(): void
    {
        $data = $this->build($this->facts(town: 'Stäfa', canton: Canton::ZH));

        self::assertSame('EventVenue', $data['@type']);
        self::assertArrayNotHasKey('address', $data);
        self::assertSame('Kanton Zürich', self::array($data, 'containedInPlace')['name']);
    }

    public function test_a_canton_alone_is_named(): void
    {
        $data = $this->build($this->facts(canton: Canton::ZH));

        self::assertSame('EventVenue', $data['@type']);
        self::assertArrayNotHasKey('address', $data);
        self::assertSame(['@type' => 'AdministrativeArea', 'name' => 'Kanton Zürich'], $data['containedInPlace']);
    }

    public function test_a_liechtenstein_address_is_in_liechtenstein(): void
    {
        $data = $this->build($this->facts(zip: '9490', town: 'Vaduz', canton: Canton::LI));

        self::assertSame(['@type' => 'PostalAddress', 'postalCode' => '9490', 'addressLocality' => 'Vaduz', 'addressRegion' => 'Liechtenstein', 'addressCountry' => 'LI'], $data['address']);
    }

    public function test_liechtenstein_alone_is_named_without_kanton(): void
    {
        $data = $this->build($this->facts(canton: Canton::LI));

        self::assertSame(['@type' => 'AdministrativeArea', 'name' => 'Liechtenstein'], $data['containedInPlace']);
    }

    public function test_a_venue_without_a_place_is_a_bare_event_venue(): void
    {
        $data = $this->build($this->facts());

        self::assertSame('EventVenue', $data['@type']);
        foreach (['address', 'containedInPlace', 'geo'] as $key) {
            self::assertArrayNotHasKey($key, $data);
        }
    }

    public function test_coordinates_alone_keep_geo(): void
    {
        $data = $this->build($this->facts(lat: 47.2, lng: 8.7));

        self::assertSame('EventVenue', $data['@type']);
        self::assertArrayHasKey('geo', $data);
    }

    public function test_one_coordinate_is_no_geo(): void
    {
        self::assertArrayNotHasKey('geo', $this->build($this->facts(lat: 47.2)));
    }

    public function test_at_most_three_images_and_the_same_as_links(): void
    {
        $data = $this->build($this->facts(images: ['a', 'b', 'c', 'd'], sameAs: ['https://a.example', 'https://www.instagram.com/a']));

        self::assertSame(['a', 'b', 'c'], $data['image']);
        self::assertSame(['https://a.example', 'https://www.instagram.com/a'], $data['sameAs']);
    }

    /**
     * #77 (D5): a paid profile's prices and Hochzeitspakete go on the LocalBusiness node; the minimum
     * spend stays out of `priceRange`, and only a price per guest gets a `priceSpecification`.
     */
    public function test_a_paid_local_business_has_a_price_range_and_its_packages_as_offers(): void
    {
        $data = $this->build($this->facts(street: 'Seestrasse 1', zip: '8712', town: 'Stäfa', canton: Canton::ZH, lat: 47.2, lng: 8.7, prices: self::prices(), weddingPackages: self::packages()));

        self::assertSame("Menü ab CHF 145 pro Person, Saalmiete CHF 1'500–4'000", $data['priceRange']);
        self::assertSame([
            [
                '@type' => 'Offer',
                'name' => 'Ganztag',
                'price' => 185,
                'priceCurrency' => 'CHF',
                'description' => "Apéro\nMenü",
                'eligibleQuantity' => ['@type' => 'QuantitativeValue', 'minValue' => 40],
                'priceSpecification' => ['@type' => 'UnitPriceSpecification', 'price' => 185, 'priceCurrency' => 'CHF', 'unitText' => 'pro Person'],
            ],
            ['@type' => 'Offer', 'name' => 'Abendpaket', 'price' => 12500, 'priceCurrency' => 'CHF'],
        ], $data['makesOffer']);
        self::assertSame(['@context', '@type', '@id', 'name', 'url', 'description', 'address', 'geo', 'maximumAttendeeCapacity', 'priceRange', 'makesOffer'], array_keys($data));
    }

    public function test_room_rent_from_alone_is_a_price_range_and_the_minimum_spend_alone_is_none(): void
    {
        $address = ['zip' => '8712', 'town' => 'Stäfa'];

        self::assertSame('Saalmiete ab CHF 900', $this->build($this->facts(...$address, prices: new DetailPrices(900, null, null, null)))['priceRange']);
        self::assertArrayNotHasKey('priceRange', $this->build($this->facts(...$address, prices: new DetailPrices(null, null, null, 5000))));
    }

    public function test_a_gratis_profile_has_neither_price_range_nor_offers(): void
    {
        // The read model gives a Gratis venue NULL prices and no packages (S19).
        $data = $this->build($this->facts(street: 'Seestrasse 1', zip: '8712', town: 'Stäfa', canton: Canton::ZH));

        self::assertSame(['EventVenue', 'LocalBusiness'], $data['@type']);
        self::assertArrayNotHasKey('priceRange', $data);
        self::assertArrayNotHasKey('makesOffer', $data);
    }

    public function test_an_event_venue_without_an_address_has_neither_price_range_nor_offers(): void
    {
        // schema.org gives priceRange and makesOffer to LocalBusiness and Organization only (D5).
        $data = $this->build($this->facts(canton: Canton::ZH, prices: self::prices(), weddingPackages: self::packages()));

        self::assertSame('EventVenue', $data['@type']);
        self::assertArrayNotHasKey('priceRange', $data);
        self::assertArrayNotHasKey('makesOffer', $data);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function shapes(): iterable
    {
        yield 'full' => [['street' => 'Seestrasse 1', 'zip' => '8712', 'town' => 'Stäfa', 'canton' => Canton::ZH, 'lat' => 47.2, 'lng' => 8.7]];
        yield 'zip and town' => [['zip' => '8712', 'town' => 'Stäfa']];
        yield 'canton only' => [['canton' => Canton::ZH]];
        yield 'nothing' => [[]];
        yield 'empty strings' => [['street' => '', 'zip' => '', 'town' => '']];
        yield 'paid with empty prices and a bare package' => [['zip' => '8712', 'town' => 'Stäfa', 'prices' => new DetailPrices(null, null, null, null), 'weddingPackages' => [new DetailWeddingPackage('Brunch', 60, PriceUnit::PerGuest, null, null)]]];
    }

    /**
     * @param array<string, mixed> $shape
     */
    #[DataProvider('shapes')]
    public function test_no_shape_has_contact_keys_or_empty_values(array $shape): void
    {
        $data = $this->build($this->facts(...$shape));

        self::assertArrayNotHasKey('telephone', $data);
        self::assertArrayNotHasKey('email', $data);
        array_walk_recursive($data, static function (mixed $value): void {
            self::assertNotContains($value, [null, '']);
        });
        foreach ($data as $key => $value) {
            self::assertNotSame([], $value, $key);
        }
        if (isset($data['address'])) {
            foreach (self::array($data, 'address') as $key => $value) {
                self::assertNotSame([], $value, $key);
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function array(array $data, string $key): array
    {
        self::assertIsArray($data[$key]);

        /* @var array<string, mixed> */
        return $data[$key];
    }

    /**
     * @return array<string, mixed>
     */
    private function build(VenueFacts $facts): array
    {
        $builder = self::getContainer()->get(VenueJsonLd::class);
        self::assertInstanceOf(VenueJsonLd::class, $builder);

        return $builder->build($facts);
    }

    private static function prices(): DetailPrices
    {
        return new DetailPrices(1500, 4000, 145, 5000);
    }

    /**
     * @return list<DetailWeddingPackage>
     */
    private static function packages(): array
    {
        return [
            new DetailWeddingPackage('Ganztag', 185, PriceUnit::PerGuest, "Apéro\nMenü", 40),
            new DetailWeddingPackage('Abendpaket', 12500, PriceUnit::Flat, null, null),
        ];
    }

    /**
     * @param list<string>               $images
     * @param list<string>               $sameAs
     * @param list<DetailWeddingPackage> $weddingPackages
     */
    private function facts(
        ?string $street = null,
        ?string $zip = null,
        ?string $town = null,
        ?Canton $canton = null,
        ?float $lat = null,
        ?float $lng = null,
        array $images = [],
        array $sameAs = [],
        ?DetailPrices $prices = null,
        array $weddingPackages = [],
    ): VenueFacts {
        return new VenueFacts('Schloss Au', 'https://example.ch/v', 'Ein Schloss.', 120, $street, $zip, $town, $canton, $lat, $lng, $images, $sameAs, $prices, $weddingPackages);
    }
}
