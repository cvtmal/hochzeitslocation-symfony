<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Factory\PortalVenueAccessFactory;
use App\Portal\Command\CreateOwnLocation;
use App\Portal\Entity\PortalUser;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Portal\PortalSession;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\ValueObject\VenueKind;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * The entry flow on a location that exists (#97): the screens of chapter 1, the chapter pages, the hand-over to the
 * wizard. What a screen writes is `EntrySaverTest`'s.
 */
final class EntryVenueFlowTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use PortalSession;

    private const string NEXT = 'Weiter';
    private const string LEAVE = 'Speichern & beenden';

    public function test_without_a_screen_the_flow_hands_over_to_the_wizard(): void
    {
        $location = $this->location($this->logInAsManager());

        $this->client->request('GET', $location.'/eintragen');

        self::assertResponseRedirects($location.'/einrichten');
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function screens(): iterable
    {
        yield 'Art' => ['art', '/eintragen/lage', 'mainKind', 'castle'];
        yield 'Lage' => ['lage', '/eintragen/adresse', 'mainSetting', 'forest'];
        yield 'Adresse' => ['adresse', '/eintragen/gaeste', 'name', 'Seehaus am Zürichsee'];
        yield 'Gäste' => ['gaeste', '/eintragen/kapitel/2', 'capacityMax', '140'];
    }

    #[DataProvider('screens')]
    public function test_both_buttons_save_and_remember_the_screen(string $screen, string $next, string $field, string $value): void
    {
        $location = $this->location($this->logInAsManager());
        $url = $location.'/eintragen/'.$screen;

        $this->press($this->open($url), self::LEAVE, [$field => $value]);
        self::assertResponseRedirects('/konto', Response::HTTP_SEE_OTHER);
        $overview = $this->client->followRedirect();
        $this->client->click($overview->selectLink('Weiter eintragen')->link());
        self::assertResponseRedirects($url);
        $page = $this->client->followRedirect();
        self::assertSame($value, $this->value($page, $field));

        $this->press($page, self::NEXT);
        self::assertResponseRedirects($location.$next, Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        // Behind the last built screen the wizard goes on, so the flow remembers none.
        $this->client->request('GET', $location.'/eintragen');
        self::assertResponseRedirects('gaeste' === $screen ? $location.'/einrichten' : $location.$next);
    }

    public function test_the_chapter_pages_lead_back_to_the_last_screen_and_on_to_the_wizard(): void
    {
        $location = $this->location($this->logInAsManager());

        foreach ([2 => 'Zeig, was deine Location besonders macht', 3 => 'Prüfen und veröffentlichen'] as $chapter => $title) {
            $page = $this->open($location.'/eintragen/kapitel/'.$chapter);

            self::assertSame($title, $page->filter('h1')->text());
            self::assertSame($location.'/eintragen/gaeste', $page->selectLink('Zurück')->attr('href'));
            self::assertSame($location.'/einrichten', $page->selectLink(self::NEXT)->attr('href'));
            self::assertSame('/konto', $page->selectLink(self::LEAVE)->attr('href'));
        }
    }

    public function test_a_screen_that_is_not_built_hands_over_to_the_wizard(): void
    {
        $location = $this->location($this->logInAsManager());

        foreach (['trauung', 'uebersicht'] as $screen) {
            $this->client->request('GET', $location.'/eintragen/'.$screen);
            self::assertResponseRedirects($location.'/einrichten', message: $screen);
        }

        $this->client->request('GET', $location.'/eintragen/nirgendwo');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function test_saving_one_screen_leaves_the_others_alone(): void
    {
        $location = $this->location($this->logInAsManager());

        $this->press($this->open($location.'/eintragen/art'), self::NEXT, ['mainKind' => 'castle']);

        self::assertSame('lake', $this->value($this->open($location.'/eintragen/lage'), 'mainSetting'));
        $page = $this->open($location.'/eintragen/adresse');
        self::assertSame(['Seehaus Meilen', 'Seestrasse 1', '8706 Meilen'], array_map(fn (string $field): ?string => $this->value($page, $field), ['name', 'street', 'town']));
        $page = $this->open($location.'/eintragen/gaeste');
        self::assertSame(['20', '60', '100', '120', 'exclusive'], array_map(fn (string $field): ?string => $this->value($page, $field), ['capacityMin', 'capacityIdealMin', 'capacityIdealMax', 'capacityMax', 'usage']));
    }

    public function test_an_empty_name_is_refused_because_the_location_has_one(): void
    {
        $location = $this->location($this->logInAsManager());

        $page = $this->press($this->open($location.'/eintragen/adresse'), self::LEAVE, ['name' => '']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('true', $page->filter('input[name="entry[name]"]')->attr('aria-invalid'));
        self::assertSame('Seehaus Meilen', $this->connection->fetchOne('SELECT name FROM venues'));
    }

    public function test_a_published_location_has_no_entry_flow(): void
    {
        $venue = DetailVenues::minimal();
        PortalVenueAccessFactory::new()->active()->create(['user' => $this->logInAsManager(), 'venue' => $venue]);
        $location = '/konto/locations/'.$venue->number();

        foreach (['', '/kapitel/2', '/art', '/trauung'] as $suffix) {
            $this->client->request('GET', $location.'/eintragen'.$suffix);
            self::assertResponseRedirects($location, message: $suffix);
        }
    }

    public function test_the_chapter_pictures_are_served(): void
    {
        $location = $this->location($this->logInAsManager());

        foreach (['/konto/eintragen', $location.'/eintragen/kapitel/2', $location.'/eintragen/kapitel/3'] as $url) {
            $picture = $this->open($url)->filter('.entry__picture');
            self::assertSame('', $picture->attr('alt'));

            $this->client->request('GET', (string) $picture->attr('src'));
            self::assertResponseIsSuccessful($url);
            self::assertResponseHeaderSame('Content-Type', 'image/svg+xml', $url);
        }
    }

    /**
     * What chapter 1 leaves behind: every answer given, no screen remembered.
     *
     * @return string the location's path in `/konto`
     */
    private function location(PortalUser $manager): string
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $number = $bus->dispatch(new CreateOwnLocation(
            $manager->id(),
            'Seehaus Meilen',
            120,
            '8706 Meilen',
            street: 'Seestrasse 1',
            mainKind: VenueKind::Villa,
            setting: 'lake',
            capacityMin: 20,
            capacityIdealMin: 60,
            capacityIdealMax: 100,
            usage: 'exclusive',
        ))->last(HandledStamp::class)?->getResult();
        self::assertIsInt($number);

        return '/konto/locations/'.$number;
    }

    private function open(string $url): Crawler
    {
        $page = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful($url);

        return $page;
    }

    /**
     * @param array<string, string> $fields
     */
    private function press(Crawler $page, string $button, array $fields = []): Crawler
    {
        $values = [];
        foreach ($fields as $field => $value) {
            $values['entry['.$field.']'] = $value;
        }

        return $this->client->submit($page->selectButton($button)->form(), $values);
    }

    private function value(Crawler $page, string $field): ?string
    {
        $values = $page->selectButton(self::NEXT)->form()->getValues();
        $value = $values['entry['.$field.']'] ?? null;

        return null === $value ? null : (string) $value;
    }
}
