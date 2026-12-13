<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Geo\ValueObject\TransportKind;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Integration\Venues\UsesTransportPoints;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Http\SwisstopoSearchResponses;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * Staff's address card with #85 (R-45, R-47): a new address is looked up at swisstopo on saving, the canton
 * follows the town, the pin map sits above the coordinates, which stay numbers for staff. swisstopo is
 * SwisstopoSearchResponses, never the network.
 */
final class AddressCardGeocodingTest extends WebTestCase
{
    use AdminSession {
        setUp as private adminSetUp;
        tearDown as private adminTearDown;
    }
    use Factories;
    use ImportsTownDataset;
    use UsesTransportPoints;

    private const string SEARCH_TEXT = 'Sonnenbergstrasse 12 6010 Kriens';

    protected function setUp(): void
    {
        SwisstopoSearchResponses::reset();
        $this->adminSetUp();
        $this->loadPoints();
    }

    protected function tearDown(): void
    {
        SwisstopoSearchResponses::reset();
        $this->adminTearDown();
    }

    public function test_a_new_address_stores_the_point_swisstopo_found_and_the_canton_of_the_town(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::withoutPlace();
        SwisstopoSearchResponses::answer(self::SEARCH_TEXT, self::KRIENS_LAT, self::KRIENS_LNG);

        $this->save($venue, ['town' => '6010 Kriens', 'street' => 'Sonnenbergstrasse 12']);

        self::assertResponseRedirects('/admin/locations/'.$venue->number().'#adresse');
        self::assertSame([self::SEARCH_TEXT], SwisstopoSearchResponses::requested());
        self::assertSame(
            ['lu', '6010', 'Sonnenbergstrasse 12', self::KRIENS_LAT, self::KRIENS_LNG, false],
            array_values((array) $this->connection->fetchAssociative('SELECT canton_code, zip, street, lat, lng, coordinates_from_town FROM venues WHERE id = ?', [$venue->id()])),
        );
        self::assertSame([...$this->nearest(TransportKind::Station, self::KRIENS_LAT, self::KRIENS_LNG), false], $this->storedPairs($venue->number())[0]);

        $crawler = $this->client->followRedirect();
        self::assertSame(['lat' => self::KRIENS_LAT, 'lng' => self::KRIENS_LNG, 'fromTown' => false], array_intersect_key(self::pinProps($crawler), ['lat' => 1, 'lng' => 1, 'fromTown' => 1]));
        self::assertSame(['automatisch', 'automatisch', 'automatisch'], self::distanceSources($crawler));
        self::assertCount(0, $crawler->filter('#adresse .venue-card__hint'));
    }

    public function test_an_address_swisstopo_does_not_find_takes_the_town_centre_and_says_so(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::withoutPlace();

        $this->save($venue, ['town' => '6010 Kriens', 'street' => 'Gibtsnichtweg 99']);

        self::assertResponseRedirects();
        $kriens = DetailVenues::town('Kriens');
        self::assertSame(
            [$kriens->lat(), $kriens->lng(), true],
            array_values((array) $this->connection->fetchAssociative('SELECT lat, lng, coordinates_from_town FROM venues WHERE id = ?', [$venue->id()])),
        );
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Adresse nicht gefunden', $crawler->filter('#adresse .venue-card__hint')->text());
        self::assertTrue(self::pinProps($crawler)['fromTown']);
    }

    public function test_staff_see_the_canton_the_coordinates_and_the_pin_map_above_them(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::inCantonWithPin((string) self::LUZERN_LAT, (string) self::LUZERN_LNG, cantonCode: 'lu');

        $crawler = $this->client->request('GET', '/admin/locations/'.$venue->number());

        self::assertResponseIsSuccessful();
        $card = $crawler->filter('#adresse');
        self::assertCount(1, $card->filter('select[name="venue_address[canton]"]'));
        self::assertSame('text', $card->filter('input[name="venue_address[lat]"]')->attr('type'));
        self::assertSame('text', $card->filter('input[name="venue_address[lng]"]')->attr('type'));
        self::assertSame([
            'latInputId' => 'venue_address_lat',
            'lngInputId' => 'venue_address_lng',
            'lat' => self::LUZERN_LAT,
            'lng' => self::LUZERN_LNG,
            'fromTown' => false,
            'labels' => [
                'map' => 'Karte: Pin auf den Eingang der Location setzen',
                'pin' => 'Pin verschieben (Pfeiltasten)',
                'zoomIn' => 'Hineinzoomen',
                'zoomOut' => 'Herauszoomen',
                'attribution' => '© swisstopo',
            ],
        ], self::pinProps($crawler));
        // The mount comes before the coordinates row.
        $html = (string) $card->html();
        self::assertLessThan(strpos($html, 'venue-card__coordinates'), strpos($html, 'data-island="pin-map"'));
    }

    public function test_a_venue_without_coordinates_hands_the_map_no_point(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::withoutPlace();

        $props = self::pinProps($this->client->request('GET', '/admin/locations/'.$venue->number()));

        self::assertNull($props['lat']);
        self::assertNull($props['lng']);
    }

    /**
     * @return array<string, mixed>
     */
    private static function pinProps(Crawler $crawler): array
    {
        $mount = $crawler->filter('#adresse [data-island="pin-map"]');
        self::assertCount(1, $mount);
        $props = json_decode((string) $mount->attr('data-props'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($props);

        return $props;
    }

    /**
     * @return list<string> the marker of the station, motorway and airport pair, in that order
     */
    private static function distanceSources(Crawler $crawler): array
    {
        return $crawler->filter('#adresse [data-distance-source]')->each(static fn (Crawler $source): string => trim($source->text()));
    }

    /**
     * @param array<string, string> $values
     */
    private function save(Venue $venue, array $values): Crawler
    {
        $form = $this->client->request('GET', '/admin/locations/'.$venue->number())->filter('form[name="venue_address"]')->selectButton('Speichern')->form();
        foreach ($values as $field => $value) {
            $form['venue_address['.$field.']'] = $value;
        }

        return $this->client->submit($form);
    }
}
