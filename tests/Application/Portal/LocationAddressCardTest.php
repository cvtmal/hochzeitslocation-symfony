<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Factory\PortalVenueAccessFactory;
use App\Geo\ValueObject\TransportKind;
use App\Portal\Entity\PortalUser;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Integration\Venues\UsesTransportPoints;
use App\Tests\Support\Http\SwisstopoSearchResponses;
use App\Tests\Support\Portal\PortalSession;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueKind;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * The manager's address card (#85, R-45, R-46, R-47): no canton, no coordinates to type, a pin map instead;
 * a new address is looked up at swisstopo; a distance the manager corrected survives the next save that moves
 * the pin (Done-when 3), and emptying it computes it again. swisstopo is SwisstopoSearchResponses.
 */
final class LocationAddressCardTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use PortalSession {
        setUp as private portalSetUp;
        tearDown as private portalTearDown;
    }
    use UsesTransportPoints;

    // swisstopo's answers: the first street at Sonnenbergstrasse (KRIENS_*), the second on Luzern station (LUZERN_*).
    private const string FIRST = 'Sonnenbergstrasse 12';
    private const string FIRST_TEXT = 'Sonnenbergstrasse 12 6010 Kriens';
    private const string SECOND = 'Obernauerstrasse 5';
    private const string SECOND_TEXT = 'Obernauerstrasse 5 6010 Kriens';

    protected function setUp(): void
    {
        SwisstopoSearchResponses::reset();
        $this->portalSetUp();
        $this->loadPoints();
    }

    protected function tearDown(): void
    {
        SwisstopoSearchResponses::reset();
        $this->portalTearDown();
    }

    public function test_the_card_has_a_pin_map_and_neither_a_canton_nor_coordinates_to_type(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());

        $crawler = $this->client->request('GET', $this->url($venue));

        self::assertResponseIsSuccessful();
        $card = $crawler->filter('#adresse');
        self::assertCount(0, $card->filter('[name="venue_address[canton]"]'));
        self::assertSame('hidden', $card->filter('input[name="venue_address[lat]"]')->attr('type'));
        self::assertSame('hidden', $card->filter('input[name="venue_address[lng]"]')->attr('type'));
        self::assertCount(0, $card->filter('label[for="venue_address_lat"], label[for="venue_address_lng"]'));
        $props = self::pinProps($crawler);
        self::assertSame(['venue_address_lat', 'venue_address_lng'], [$props['latInputId'], $props['lngInputId']]);
        self::assertSame('© swisstopo', $props['labels']['attribution']);
    }

    public function test_the_editor_and_its_card_saves_open_the_tile_host_in_the_csp(): void
    {
        // #85, P-12: the route default `_csp: pinmap` on every editor route, a 422 re-render included.
        $venue = $this->managedVenue($this->logInAsManager());

        $this->client->request('GET', $this->url($venue));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString("img-src 'self' https://wmts.geo.admin.ch;", (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));

        // #86: one save route; an invalid card re-renders the whole page.
        $this->client->request('POST', $this->url($venue), ['venue_capacity' => ['capacityMax' => '0']]);
        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $this->client->getCrawler()->filter('[data-island="pin-map"]'));
        self::assertStringContainsString("img-src 'self' https://wmts.geo.admin.ch;", (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));

        $this->client->request('GET', '/konto');
        self::assertStringNotContainsString('wmts.geo.admin.ch', (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));
    }

    public function test_a_new_address_moves_the_pin_and_the_canton_follows_the_town(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());
        SwisstopoSearchResponses::answer(self::FIRST_TEXT, self::KRIENS_LAT, self::KRIENS_LNG);

        $this->post($venue, ['town' => '6010 Kriens', 'street' => self::FIRST]);

        self::assertResponseRedirects($this->url($venue));
        self::assertSame([self::FIRST_TEXT], SwisstopoSearchResponses::requested());
        self::assertSame(
            ['lu', self::FIRST, self::KRIENS_LAT, self::KRIENS_LNG, false],
            array_values((array) $this->connection->fetchAssociative('SELECT canton_code, street, lat, lng, coordinates_from_town FROM venues WHERE id = ?', [$venue->id()])),
        );
        $props = self::pinProps($this->client->followRedirect());
        self::assertSame([self::KRIENS_LAT, self::KRIENS_LNG], [$props['lat'], $props['lng']]);
    }

    public function test_a_crafted_canton_is_a_422_and_changes_nothing(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());

        $this->post($venue, ['street' => self::FIRST, 'canton' => 'zh']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(['be', null], array_values((array) $this->connection->fetchAssociative('SELECT canton_code, street FROM venues WHERE id = ?', [$venue->id()])));
        self::assertSame([], SwisstopoSearchResponses::requested());
    }

    public function test_the_town_is_required(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());

        $crawler = $this->post($venue, ['town' => '']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('Bitte gib PLZ und Ort an.', $crawler->filter('#adresse')->text());
        self::assertNotNull($this->connection->fetchOne('SELECT town_id FROM venues WHERE id = ?', [$venue->id()]));
    }

    public function test_a_corrected_station_survives_a_new_address_and_emptying_it_computes_it_again(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());
        SwisstopoSearchResponses::answer(self::FIRST_TEXT, self::KRIENS_LAT, self::KRIENS_LNG);
        SwisstopoSearchResponses::answer(self::SECOND_TEXT, self::LUZERN_LAT, self::LUZERN_LNG);
        $this->post($venue, ['town' => '6010 Kriens', 'street' => self::FIRST]);
        self::assertResponseRedirects();

        $this->post($venue, ['stationKm' => '0.4', 'stationName' => 'Kriens Busterminal']);
        self::assertResponseRedirects();
        self::assertSame(['von Hand', 'automatisch', 'automatisch'], self::distanceSources($this->client->followRedirect()));

        $this->post($venue, ['street' => self::SECOND]);
        self::assertResponseRedirects();
        self::assertSame([self::FIRST_TEXT, self::SECOND_TEXT], SwisstopoSearchResponses::requested());
        self::assertSame([
            ['0.4', 'Kriens Busterminal', true],
            [...$this->nearest(TransportKind::MotorwayExit, self::LUZERN_LAT, self::LUZERN_LNG), false],
            [...$this->nearest(TransportKind::Airport, self::LUZERN_LAT, self::LUZERN_LNG), false],
        ], $this->storedPairs($venue->number()));
        self::assertSame(['von Hand', 'automatisch', 'automatisch'], self::distanceSources($this->client->followRedirect()));

        $this->post($venue, ['stationKm' => '', 'stationName' => '']);
        self::assertResponseRedirects();
        self::assertSame([...$this->nearest(TransportKind::Station, self::LUZERN_LAT, self::LUZERN_LNG), false], $this->storedPairs($venue->number())[0]);
        self::assertSame(['automatisch', 'automatisch', 'automatisch'], self::distanceSources($this->client->followRedirect()));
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
     * Sends what a browser would for the page's one form (#86; the hidden lat/lng as loaded), plus `$fields` over
     * the address card.
     *
     * @param array<string, string> $fields
     */
    private function post(Venue $venue, array $fields): Crawler
    {
        $form = $this->client->request('GET', $this->url($venue))->filter('form#location-form')->form();

        return $this->client->request('POST', $form->getUri(), array_replace_recursive($form->getPhpValues(), ['venue_address' => $fields]));
    }

    private function managedVenue(PortalUser $manager): Venue
    {
        $venue = DetailVenues::minimal(mainKind: VenueKind::Hall);
        PortalVenueAccessFactory::new()->active()->create(['user' => $manager, 'venue' => $venue]);

        return $venue;
    }

    private function url(Venue $venue): string
    {
        return '/konto/locations/'.$venue->number();
    }
}
