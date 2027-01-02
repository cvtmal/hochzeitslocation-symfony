<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Cms\Form\VenueWeddingData;
use App\Factory\PortalVenueAccessFactory;
use App\Factory\SubmissionFactory;
use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenueTranslationFactory;
use App\Portal\Command\CreateOwnLocation;
use App\Portal\Entity\PortalUser;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Portal\PortalSession;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Events;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * The entry flow on a location that exists (#97): the screens of chapters 1 and 2, the chapter pages, where an
 * entry goes on. What a screen writes is `EntrySaverTest`'s.
 */
final class EntryVenueFlowTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use PortalSession;

    private const string NEXT = 'Weiter';
    private const string LEAVE = 'Speichern & beenden';
    private const array CHIP_SCREENS = ['trauung', 'ausstattung', 'essen', 'stil'];

    /** Who leaves after chapter 1 was not asked for a package yet, and the one of the sign-up link must not get lost. */
    public function test_a_new_location_goes_on_with_the_package_of_the_sign_up_link(): void
    {
        $manager = $this->logInAsManager();
        $this->connection->executeStatement("UPDATE portal_users SET signup_package = 'premium' WHERE id = ?", [$manager->id()]);
        $location = $this->location($manager);

        $this->client->request('GET', $location.'/eintragen');

        self::assertResponseRedirects($location.'/eintragen/paket');
        self::assertSame('premium', $this->client->followRedirect()->filter('input[name="entry[package]"][checked]')->attr('value'));
    }

    public function test_an_entry_without_a_screen_opens_at_the_first_one_without_a_value(): void
    {
        $location = $this->location($this->logInAsManager());
        $this->connection->executeStatement('UPDATE portal_submissions SET current_screen = NULL');
        $this->client->request('GET', $location.'/eintragen');
        self::assertResponseRedirects($location.'/eintragen/paket');

        $this->connection->executeStatement("UPDATE portal_submissions SET requested_package = 'premium'");

        $this->client->request('GET', $location.'/eintragen');

        self::assertResponseRedirects($location.'/eintragen/trauung');
    }

    public function test_an_entry_with_every_value_opens_at_the_overview(): void
    {
        $location = $this->location($this->logInAsManager());
        foreach (['paket' => ['package' => 'premium'], 'trauung' => ['ceremony' => ['chapel']], 'ausstattung' => ['amenity' => ['parking']], 'essen' => ['dining' => ['vegan']], 'stil' => ['style' => ['modern']], 'text' => [], 'kontakt' => []] as $screen => $fields) {
            $this->press($this->open($location.'/eintragen/'.$screen), self::NEXT, $fields);
            self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER, $screen);
        }
        VenuePhotoFactory::createOne(['venue' => VenueFactory::find(['name' => 'Seehaus Meilen'])]);
        $this->connection->executeStatement('UPDATE portal_submissions SET current_screen = NULL');

        $this->client->request('GET', $location.'/eintragen');

        self::assertResponseRedirects($location.'/eintragen/uebersicht');
    }

    public function test_a_claimed_location_opens_at_the_overview(): void
    {
        $location = $this->location($this->logInAsManager());
        $this->connection->executeStatement('DELETE FROM portal_submissions');

        $this->client->request('GET', $location.'/eintragen');

        self::assertResponseRedirects($location.'/eintragen/uebersicht');
    }

    /** The old wizard asked for name, town and guests, then for texts and the contact; it stored no screen (R-85). */
    public function test_an_entry_from_the_old_wizard_goes_on_with_every_value_it_had(): void
    {
        $venue = VenueFactory::new()->withoutLocation()->create(['name' => 'Gasthof Linde', 'status' => VenueStatus::Unpublished]);
        VenueTranslationFactory::createOne(['venue' => $venue, 'summary' => 'Ein Gasthof mit Garten.']);
        SubmissionFactory::createOne(['venue' => $venue]);
        PortalVenueAccessFactory::new()->active()->create(['user' => $this->logInAsManager(), 'venue' => $venue]);
        $this->connection->executeStatement("UPDATE venues SET town_id = (SELECT id FROM towns WHERE name = 'Meilen' LIMIT 1), canton_code = (SELECT canton_code FROM towns WHERE name = 'Meilen' LIMIT 1), zip = '8706', street = NULL, capacity_max = 80, inquiry_email = 'linde@example.ch', phone = '+41441234567' WHERE id = ?", [$venue->id()]);
        $location = '/konto/locations/'.$venue->number();
        $old = 'SELECT v.name, v.zip, v.town_id, v.capacity_max, v.inquiry_email, v.phone, t.summary FROM venues v JOIN venue_translations t ON t.venue_id = v.id WHERE v.id = ?';
        $before = $this->connection->fetchAssociative($old, [$venue->id()]);

        $this->client->request('GET', $location.'/eintragen');
        self::assertResponseRedirects($location.'/eintragen/art');
        $page = $this->client->followRedirect();

        foreach (['lage', 'adresse', 'gaeste', 'kapitel/2', 'trauung', 'ausstattung', 'essen', 'fotos', 'stil', 'text', 'kapitel/3', 'uebersicht'] as $next) {
            $this->press($page, self::NEXT, ['lage' => ['mainKind' => 'restaurant'], 'adresse' => ['mainSetting' => 'lake'], 'trauung' => ['package' => 'free']][$next] ?? []);
            self::assertResponseRedirects($location.'/eintragen/'.$next, Response::HTTP_SEE_OTHER);
            $page = $this->client->followRedirect();
            if (str_starts_with($next, 'kapitel/')) {
                $page = $this->client->click($page->selectLink(self::NEXT)->link());
            }
        }

        self::assertSame($before, $this->connection->fetchAssociative($old, [$venue->id()]));
        self::assertSame('Ein Gasthof mit Garten.', $page->filter('#punkt-text dd')->first()->text());
    }

    /**
     * @return iterable<string, array{string, string, string, string|list<string>}>
     */
    public static function screens(): iterable
    {
        yield 'Art' => ['art', '/eintragen/lage', 'mainKind', 'castle'];
        yield 'Lage' => ['lage', '/eintragen/adresse', 'mainSetting', 'forest'];
        yield 'Adresse' => ['adresse', '/eintragen/gaeste', 'name', 'Seehaus am Zürichsee'];
        yield 'Gäste' => ['gaeste', '/eintragen/kapitel/2', 'capacityMax', '140'];
        yield 'Trauung' => ['trauung', '/eintragen/ausstattung', 'ceremony', ['chapel']];
        yield 'Ausstattung' => ['ausstattung', '/eintragen/essen', 'amenity', ['parking']];
        yield 'Essen' => ['essen', '/eintragen/fotos', 'dining', ['vegan']];
        yield 'Stil' => ['stil', '/eintragen/text', 'style', ['modern']];
        yield 'Text' => ['text', '/eintragen/kapitel/3', 'summary', 'Ein Haus am See.'];
        yield 'Kontakt' => ['kontakt', '/eintragen/uebersicht', 'contactPerson', 'Anna Muster'];
        yield 'Paket' => ['paket', '/eintragen/trauung', 'package', 'standard'];
    }

    /**
     * @param string|list<string> $value
     */
    #[DataProvider('screens')]
    public function test_both_buttons_save_and_remember_the_screen(string $screen, string $next, string $field, string|array $value): void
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
        do {
            $this->client->followRedirect();
        } while ($this->client->getResponse()->isRedirection());
        self::assertResponseIsSuccessful();

        // A chapter page is not remembered.
        $this->client->request('GET', $location.'/eintragen');
        self::assertResponseRedirects($location.(['gaeste' => '/eintragen/paket', 'text' => '/eintragen/kontakt'][$screen] ?? $next));
    }

    public function test_the_chapter_pages_lead_back_to_the_last_screen_and_on_to_the_next(): void
    {
        $location = $this->location($this->logInAsManager());

        $pages = [
            2 => ['Zeig, was deine Location besonders macht', '/eintragen/gaeste', '/eintragen/paket'],
            3 => ['Prüfen und veröffentlichen', '/eintragen/text', '/eintragen/kontakt'],
        ];
        foreach ($pages as $chapter => [$title, $back, $next]) {
            $page = $this->open($location.'/eintragen/kapitel/'.$chapter);

            self::assertSame($title, $page->filter('h1')->text());
            self::assertSame($location.$back, $page->selectLink('Zurück')->attr('href'));
            self::assertSame($location.$next, $page->selectLink(self::NEXT)->attr('href'));
            self::assertSame('/konto', $page->selectLink(self::LEAVE)->attr('href'));
        }
    }

    public function test_an_unknown_screen_is_not_found(): void
    {
        $this->client->request('GET', $this->location($this->logInAsManager()).'/eintragen/nirgendwo');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function test_weiter_walks_to_the_overview_with_every_screen_left_empty(): void
    {
        $location = $this->location($this->logInAsManager());
        $page = $this->open($location.'/eintragen/trauung');

        foreach (['ausstattung', 'essen', 'fotos', 'stil', 'text'] as $next) {
            $this->press($page, self::NEXT);
            self::assertResponseRedirects($location.'/eintragen/'.$next, Response::HTTP_SEE_OTHER);
            $page = $this->client->followRedirect();
        }

        $this->press($page, self::NEXT, ['summary' => '']);
        self::assertResponseRedirects($location.'/eintragen/kapitel/3', Response::HTTP_SEE_OTHER);
        $page = $this->client->click($this->client->followRedirect()->selectLink(self::NEXT)->link());

        $this->press($page, self::NEXT);
        self::assertResponseRedirects($location.'/eintragen/uebersicht', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    public function test_a_fourth_stil_word_is_refused_and_the_ticks_stay(): void
    {
        $location = $this->location($this->logInAsManager());
        $words = ['romantic', 'elegant', 'modern', 'boho'];

        $page = $this->press($this->open($location.'/eintragen/stil'), self::NEXT, ['style' => $words]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $error = $page->filter('fieldset.entry-chips .field__error');
        self::assertSame('Wähle höchstens drei Wörter. Bitte eines abwählen.', $error->text());
        self::assertSame($error->attr('id'), $page->filter('fieldset.entry-chips')->attr('aria-describedby'));
        self::assertEqualsCanonicalizing($words, $this->value($page, 'style'));
        self::assertSame(0, $this->connection->fetchOne("SELECT COUNT(*) FROM venue_terms WHERE term_group = 'style'"));
    }

    public function test_the_chips_are_open_and_only_essen_has_the_button_for_all(): void
    {
        $location = $this->location($this->logInAsManager());

        foreach (self::CHIP_SCREENS as $screen) {
            $page = $this->open($location.'/eintragen/'.$screen);
            self::assertCount(0, $page->filter('details'), $screen);
            self::assertGreaterThan(0, $page->filter('.entry-chips .chip-check')->count(), $screen);

            $button = $page->filter('.entry-chips [data-tick-values]');
            self::assertCount('essen' === $screen ? 1 : 0, $button, $screen);
            if ('essen' === $screen) {
                self::assertSame('Alles möglich', $button->text());
                self::assertSame('button', $button->attr('type'));
                self::assertNotNull($button->attr('hidden'));
                self::assertSame(implode(' ', VenueWeddingData::DIET_CODES), $button->attr('data-tick-values'));
                self::assertCount(1, $page->filter('script[src*="tick-values"]'));
            }
        }

        $legends = $this->open($location.'/eintragen/ausstattung')->filter('.entry-chips__legend');
        self::assertCount(4, $legends);
        self::assertStringNotContainsString('term_group', implode(' ', $legends->each(static fn (Crawler $legend): string => $legend->text())));
    }

    public function test_the_text_is_proposed_until_the_manager_writes_one(): void
    {
        $location = $this->location($this->logInAsManager());
        $url = $location.'/eintragen/text';
        $proposal = 'Seehaus Meilen ist eine Villa am See. Hier feiern bis zu 120 Gäste.';

        $page = $this->open($url);
        self::assertSame($proposal, $this->value($page, 'summary'));
        self::assertSame(mb_strlen($proposal).' / 160', $page->filter('.field__counter')->text());
        self::assertCount(1, $page->filter('script[src*="char-counter"]'));
        self::assertSame('', $this->summary(), 'a proposal is not saved by opening the page');

        $this->press($page, self::LEAVE, ['summary' => 'Unser Haus am See.']);
        self::assertSame('Unser Haus am See.', $this->value($this->open($url), 'summary'));

        $this->press($this->open($url), self::LEAVE, ['summary' => '']);
        self::assertResponseRedirects('/konto', Response::HTTP_SEE_OTHER);
        self::assertSame('', $this->summary());
    }

    /** A screen carries no token: it is stale when the location changes between the request's own read and its save. */
    public function test_a_stale_save_is_a_409_that_keeps_the_input_and_stores_nothing(): void
    {
        $url = $this->location($this->logInAsManager()).'/eintragen/text';
        $this->press($this->open($url), self::LEAVE, ['summary' => 'Unser Haus am See.']);
        self::assertResponseRedirects('/konto', Response::HTTP_SEE_OTHER);
        $page = $this->open($url);
        $audit = $this->auditRows();
        $this->changeTheLocationBeforeTheNextSave();

        $page = $this->press($page, self::NEXT, ['summary' => 'Ein neuer Kurztext.']);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertSame('Ein neuer Kurztext.', $this->value($page, 'summary'));
        self::assertStringContainsString('Diese Location wurde inzwischen geändert', $page->filter('#entry-form')->text());
        self::assertSame('Unser Haus am See.', $this->summary());
        self::assertSame('text', $this->connection->fetchOne('SELECT current_screen FROM portal_submissions'));
        self::assertSame($audit, $this->auditRows());
    }

    public function test_saving_one_screen_leaves_the_others_alone(): void
    {
        $location = $this->location($this->logInAsManager());

        $this->press($this->open($location.'/eintragen/art'), self::NEXT, ['mainKind' => 'castle']);

        self::assertSame('lake', $this->value($this->open($location.'/eintragen/lage'), 'mainSetting'));
        $page = $this->open($location.'/eintragen/adresse');
        self::assertSame(['Seehaus Meilen', 'Seestrasse 1', '8706 Meilen'], array_map(fn (string $field): string|array|null => $this->value($page, $field), ['name', 'street', 'town']));
        $page = $this->open($location.'/eintragen/gaeste');
        self::assertSame(['20', '60', '100', '120', 'exclusive'], array_map(fn (string $field): string|array|null => $this->value($page, $field), ['capacityMin', 'capacityIdealMin', 'capacityIdealMax', 'capacityMax', 'usage']));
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

        foreach (['', '/kapitel/2', '/art', '/trauung', '/kontakt', '/paket', '/uebersicht'] as $suffix) {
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
     * Somebody else's save, just before the handler reads the location under its lock. The screen itself reads through
     * DBAL, so the first `Venue` Doctrine loads is the handler's.
     */
    private function changeTheLocationBeforeTheNextSave(): void
    {
        $this->portalEntityManager()->getEventManager()->addEventListener(Events::postLoad, new class {
            private bool $done = false;

            public function postLoad(PostLoadEventArgs $event): void
            {
                $venue = $event->getObject();
                if ($this->done || !$venue instanceof Venue) {
                    return;
                }
                $this->done = true;
                $event->getObjectManager()->getConnection()->executeStatement("UPDATE venues SET updated_at = updated_at + INTERVAL '1 hour' WHERE id = ?", [$venue->id()]);
                $event->getObjectManager()->refresh($venue);
            }
        });
    }

    private function auditRows(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM admin_audit_log');
    }

    private function summary(): string
    {
        return (string) $this->connection->fetchOne("SELECT summary FROM venue_translations WHERE locale = 'de'");
    }

    /**
     * Sends the form as the browser does, so a field can be a list of ticks.
     *
     * @param array<string, string|list<string>> $fields
     */
    private function press(Crawler $page, string $button, array $fields = []): Crawler
    {
        $form = $page->selectButton($button)->form();
        $values = $form->getPhpValues();
        self::assertIsArray($values['entry']);
        $values['entry'] = $fields + $values['entry'];

        return $this->client->request('POST', $form->getUri(), $values);
    }

    /**
     * @return string|list<string>|null the ticks of a chip group, without the gaps the unticked boxes leave
     */
    private function value(Crawler $page, string $field): string|array|null
    {
        $values = $page->selectButton(self::NEXT)->form()->getPhpValues();
        self::assertIsArray($values['entry']);
        $value = $values['entry'][$field] ?? null;

        return \is_array($value) ? array_values(array_map(strval(...), $value)) : $value;
    }
}
