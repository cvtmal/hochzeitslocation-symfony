<?php

declare(strict_types=1);

namespace App\Tests\Application\Venues;

use App\Factory\VenueFactory;
use App\Factory\VenueReviewFactory;
use App\Factory\VenueSlugHistoryFactory;
use App\Factory\VenueTranslationFactory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Search\ExpertReports;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PhoneNumber;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\VenueKind;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * The venue detail page (#8). The client shares the test's connection (no reboot), so the
 * venues created here are visible to the request and rolled back afterwards.
 */
final class VenueDetailControllerTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;

    private KernelBrowser $client;
    private Connection $connection;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_renders_every_section_of_a_full_venue(): void
    {
        $venue = DetailVenues::full($this->em);
        for ($i = 1; $i <= 13; ++$i) {
            DetailVenues::minimal('andere-location-'.$i, 'Andere Location '.$i);
        }

        $crawler = $this->page('/location/'.DetailVenues::FULL_SLUG);

        self::assertSame('Schloss Seeblick – Hochzeitslocation in Zürich (ZH)', $crawler->filter('title')->text());
        self::assertSame('Schloss Seeblick: Hochzeit am See.', $crawler->filter('meta[name="description"]')->attr('content'));
        self::assertCount(1, $crawler->filter('h1'));
        self::assertStringContainsString('Schloss Seeblick', $crawler->filter('h1')->text());
        self::assertSame(['Premium', 'Beliebte Location'], $this->headBadges($crawler), 'Premium with an award: both, Premium first (R-9).');
        self::assertSame('badge badge--premium', $crawler->filter('h1 .badge')->eq(0)->attr('class'));
        self::assertSame('badge badge--award', $crawler->filter('h1 .badge')->eq(1)->attr('class'));

        // Nav: every item points at an existing section.
        $targets = $crawler->filter('.venue-nav a')->each(static fn (Crawler $a): string => (string) $a->attr('href'));
        self::assertSame(['#beschreibung', '#bilder', '#kontakt', '#standort'], $targets);
        foreach ($targets as $target) {
            self::assertCount(1, $crawler->filter($target), $target);
        }

        // Hero and gallery.
        self::assertCount(1, $crawler->filter('[fetchpriority="high"]'));
        self::assertCount(1, $crawler->filter('link[rel="preload"][as="font"]'));
        self::assertCount(3, $crawler->filter('#bilder .carousel__slide'));
        // Slides 2+ yield to the LCP slide (#41 F-M1, baseline §8 Fix 1's lever).
        self::assertCount(1, $crawler->filter('#bilder .carousel__slide:first-child img[fetchpriority="high"]'));
        self::assertCount(2, $crawler->filter('#bilder .carousel__slide img[loading="lazy"][fetchpriority="low"]'));
        self::assertSelectorExists('button[commandfor="venue-gallery"][command="show-modal"]');
        self::assertSelectorExists('dialog#venue-gallery[data-dialog]');
        self::assertCount(3, $crawler->filter('#venue-gallery .carousel__slide'));

        // Actions card.
        self::assertSelectorExists('aside.venue-actions a[href="#anfrage"]');
        self::assertSelectorExists('aside.venue-actions [data-print][hidden]');
        self::assertSelectorExists('aside.venue-actions [popovertarget="venue-share"][data-share-url="http://localhost/location/schloss-seeblick"]');
        self::assertSelectorExists('#venue-share[popover] a[href^="https://wa.me/?text="]');
        // Merken: #7's no-JS form (#13 adds the route and the behaviour).
        self::assertSelectorExists('aside.venue-actions form.merken--detail[method="post"][action="/merkliste/'.$venue->number().'"] button.merken__button');

        // From lg the title row carries Teilen, Drucken and Merken a second time; CSS shows one of each.
        self::assertCount(1, $crawler->filter('.venue-title__actions [popovertarget="venue-share"][data-share-url]'));
        self::assertCount(1, $crawler->filter('.venue-title__actions [data-print][hidden]'));
        self::assertCount(1, $crawler->filter('.venue-title__actions form.merken--detail button.merken__button'));

        // Title row, above the photos and inside <main>: the h1 is the name. The profile shows no breadcrumb; the
        // BreadcrumbList (#69) stays in the JSON-LD.
        self::assertCount(1, $crawler->filter('main .venue-top > .venue-title:first-child + .venue-hero'));
        self::assertCount(1, $crawler->filter('.venue-title__main > h1:first-child'));
        self::assertCount(0, $crawler->filter('main nav.breadcrumb'));
        self::assertSame([
            ['name' => 'Startseite', 'item' => 'http://localhost/'],
            ['name' => 'Hochzeitslocations', 'item' => 'http://localhost/locations'],
            ['name' => 'Schloss Seeblick'],
        ], $this->breadcrumbListItems($crawler));
        self::assertSame('Schloss Seeblick', trim((string) $crawler->filter('h1')->getNode(0)?->firstChild?->textContent));
        self::assertSelectorTextContains('.venue-head__place', '8001 Zürich');
        $facts = $crawler->filter('.venue-head__facts li')->each(static fn (Crawler $li): string => $li->text());
        self::assertSame(['Schloss & Burg', 'Am See', '50 - 300 Personen'], $facts);
        self::assertCount(1, $crawler->filter('.venue-head__facts li')->first()->filter('use[href$="#house"]'));
        self::assertCount(2, $crawler->filter('.venue-head__description p'));

        // Fact lists: groups in DP-7 order, two lists and no rule between them (no board draws one).
        self::assertSame(
            ['Art', 'Lage', 'Stil', 'Apéro-Location', 'Infrastruktur', 'Umgebung'],
            $crawler->filter('.venue-facts dt')->each(static fn (Crawler $dt): string => $dt->text()),
        );
        // S18: the Haupt-Art leads its row, the weitere Arten follow; Stil and the Apéro line are rows of the first list.
        $values = $crawler->filter('.venue-facts dl')->first()->filter('.venue-facts__row')->each(
            static fn (Crawler $row): array => $row->filter('dd li')->each(static fn (Crawler $li): string => $li->text()),
        );
        self::assertSame([['Schloss & Burg', 'Villa & Herrenhaus'], ['Am See'], ['Romantisch'], ['Ja']], $values);
        self::assertStringNotContainsString('Gebäudeart', $crawler->filter('main')->text());
        self::assertCount(2, $crawler->filter('.venue-facts dl'));
        self::assertCount(0, $crawler->filter('.venue-facts hr'));

        // Räume with both dialogs on the first room and none on the second.
        self::assertSame(['Rittersaal', 'Gewölbekeller'], $crawler->filter('.venue-room__name')->each(static fn (Crawler $h): string => $h->text()));
        self::assertSelectorExists('button[commandfor="room-1-info"]');
        self::assertSelectorExists('button[commandfor="room-1-facts"]');
        self::assertSelectorNotExists('button[commandfor^="room-2-"]');
        self::assertSame(['50 - 180 Personen'], $crawler->filter('.venue-room__capacity')->each(static fn (Crawler $p): string => $p->text()), 'the banquet range (#83 P-1)');
        self::assertSame(
            ['Bankett (sitzend): 50 - 180 Personen', 'Apéro, Party (stehend): 300 Personen'],
            $crawler->filter('#room-1-info li')->each(static fn (Crawler $li): string => $li->text()),
        );
        self::assertSelectorTextContains('#room-1-info', 'Der grosse Saal mit Kronleuchtern.');
        self::assertSame(['Fläche: 220 m²', 'Mit Tageslicht'], $crawler->filter('#room-1-facts li')->each(static fn (Crawler $li): string => $li->text()));
        foreach (['Raumhöhe', 'Boden', 'Seminar', 'Theater'] as $struck) {
            self::assertStringNotContainsString($struck, $crawler->filter('.venue-rooms')->text(), $struck.' was struck in #83');
        }

        // Häufige Fragen (#69): the answered «Location-Profil» questions, then the daylight row.
        self::assertSame(
            [
                'Wie viele Gäste passen in Schloss Seeblick?',
                'Wo liegt Schloss Seeblick?',
                'Kann man in Schloss Seeblick zivil oder frei heiraten?',
                'Gibt es in Schloss Seeblick eine Sperrstunde?',
                'Was kostet eine Hochzeit in Schloss Seeblick?',
                'Ist eigenes Catering in Schloss Seeblick erlaubt?',
                'Gibt es Parkplätze bei Schloss Seeblick?',
            ],
            $crawler->filter('.venue-faq__item dt')->each(static fn (Crawler $dt): string => $dt->text()),
        );
        self::assertSame(
            [
                "50–300 Gäste. 1'500 Plätze stehend zum Apéro.",
                'Seestrasse 1, 8001 Zürich. Kanton Zürich. 0.9 km bis Bahnhof Zürich Stadelhofen.',
                'Freie Trauung drinnen.',
                'Sperrstunde 02:00 Uhr.',
                'Preisniveau Mittel. Frag die Offerte direkt bei der Location an.',
                'Ja, neben dem hauseigenen Catering kannst du einen eigenen Caterer mitbringen.',
                '100 Parkplätze (kostenlos)',
            ],
            $crawler->filter('.venue-faq__item dd')->each(static fn (Crawler $dd): string => $dd->text()),
        );
        self::assertSame('Tageslicht?', $crawler->filter('.venue-faq__list > div')->last()->filter('dt')->text());
        self::assertSelectorTextSame('.venue-faq__daylight dd', 'Ja');

        // Standort.
        self::assertSelectorTextContains('#standort', 'Seestrasse 1, 8001 Zürich');
        self::assertSame(
            ['0.9 km bis Bahnhof Zürich Stadelhofen', '3.2 km bis Autobahn', '12.0 km bis Flughafen Zürich'],
            $crawler->filter('.venue-location__distances li')->each(static fn (Crawler $li): string => $li->text()),
        );

        // Kontakt: the reveal link, never the number.
        self::assertSelectorExists('#kontakt a[data-phone-reveal][rel="nofollow"][href="/location/schloss-seeblick/telefon"]');
        self::assertSelectorExists('#kontakt a[href="mailto:info@seeblick.example"][data-address="info@seeblick.example"]');
        // A paid package follows the website link (#71).
        self::assertSelectorExists('#kontakt a[href="https://seeblick.example"][rel="noopener"]');
        self::assertSelectorTextContains('#kontakt p.venue-contact__person', 'Anna Muster');
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString(DetailVenues::FULL_PHONE, $html);
        self::assertStringNotContainsString(PhoneNumber::fromE164(DetailVenues::FULL_PHONE)->display(), $html);
        self::assertStringNotContainsString('441234567', $html);

        // Dokumente.
        self::assertCount(2, $crawler->filter('.venue-documents a[href^="/media/'.$venue->number().'/"][href$=".pdf"]'));
        self::assertSelectorTextContains('.venue-documents', 'Preisliste');

        // #14's form fills the slot.
        self::assertCount(1, $crawler->filter('section#anfrage form'));

        // No own rating or reviews since #53.
        self::assertCount(0, $crawler->filter('#bewertung, .venue-rating, .venue-reviews'));

        // Ähnliche Locations: only a Gratis profile points at other venues (#71); see test_a_gratis_profile_shows_twelve_similar_venues.
        self::assertCount(0, $crawler->filter('.similar-venues'));

        // No empty headings, no inline styles or scripts.
        $this->assertNoEmptyHeadings($crawler);
        self::assertCount(0, $crawler->filter('[style]'));
        self::assertCount(0, $crawler->filter('style'));
        self::assertCount(0, $crawler->filter('script:not([src]):not([type="application/ld+json"])'));
    }

    /**
     * @return iterable<string, array{Package, ?Award, list<string>}>
     */
    public static function badges(): iterable
    {
        yield 'Premium without an award' => [Package::Premium, null, ['Premium']];
        yield 'Premium with an award' => [Package::Premium, Award::Empfehlung, ['Premium', 'Experten-Tipp']];
        yield 'Standard without an award' => [Package::Standard, null, []];
        yield 'Standard with an award' => [Package::Standard, Award::Empfehlung, ['Experten-Tipp']];
        yield 'Gratis without an award' => [Package::Free, null, []];
        yield 'Gratis with an award' => [Package::Free, Award::BeliebteLocation, ['Beliebte Location']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('badges')]
    public function test_the_head_shows_premium_and_then_the_award(Package $package, ?Award $award, array $expected): void
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage($package, $award);
        $this->em->flush();

        $crawler = $this->page('/location/'.DetailVenues::MINIMAL_SLUG);

        self::assertSame($expected, $this->headBadges($crawler));
        self::assertStringStartsWith('Gartenhaus Minimal', $crawler->filter('h1')->text());
    }

    public function test_a_published_report_gives_the_badge_and_the_section(): void
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage(Package::Premium, Award::Empfehlung);
        $this->em->flush();
        ExpertReports::insert($this->connection, $venue, ExpertReports::day(), 'heiraten-hier', quote: 'Voll bis zum <Schluss>.');

        $crawler = $this->page('/location/'.DetailVenues::MINIMAL_SLUG);

        self::assertSame(['Premium', 'Experten-Tipp', 'Von Profis empfohlen'], $this->headBadges($crawler));
        $section = $crawler->filter('.venue-content > section.venue-experts');
        self::assertCount(1, $section);
        self::assertSame('Das sagen Hochzeitsprofis', $section->filter('h2')->text());
        self::assertSame('Voll bis zum <Schluss>.', $section->filter('blockquote')->text());
        self::assertSame('DJ Junus, Hochzeits-DJ', $section->filter('.venue-experts__author')->text());
        self::assertSame(['/profi-empfehlungen/heiraten-hier'], $section->filter('a')->each(static fn (Crawler $link): string => (string) $link->attr('href')));
    }

    public function test_a_draft_or_future_report_gives_neither_badge_nor_section(): void
    {
        $venue = DetailVenues::minimal();
        ExpertReports::insert($this->connection, $venue, null, 'entwurf');
        ExpertReports::insert($this->connection, $venue, ExpertReports::day('+1 day'), 'morgen');

        $crawler = $this->page('/location/'.DetailVenues::MINIMAL_SLUG);

        self::assertSame([], $this->headBadges($crawler));
        self::assertSelectorNotExists('.venue-experts');
    }

    /**
     * Without a quote the cover stands in, with a play mark for a video: our own image, no player and no video host.
     */
    public function test_an_airport_is_named_once(): void
    {
        DetailVenues::minimal()->changeDistances(null, null, null, null, '12.0', 'Flughafen Zürich');
        $this->em->flush();

        $page = $this->page('/location/'.DetailVenues::MINIMAL_SLUG);

        self::assertSame(['12.0 km bis Flughafen Zürich'], $page->filter('.venue-location__distances li')->each(static fn (Crawler $li): string => $li->text()));
        self::assertStringNotContainsString('Flughafen Flughafen', (string) $this->client->getResponse()->getContent());
    }

    public function test_a_report_without_a_quote_shows_its_cover_with_a_play_mark(): void
    {
        $venue = DetailVenues::minimal();
        ExpertReports::insert($this->connection, $venue, ExpertReports::day(), 'mit-video', videoUrl: 'https://vimeo.com/76979871');
        ExpertReports::insert($this->connection, $venue, ExpertReports::day('-1 day'), 'ohne-video');
        $this->connection->executeStatement(
            "UPDATE expert_reports SET cover = ?, cover_extension = 'jpg'",
            [json_encode(['width' => 1600, 'height' => 800, 'dominantColor' => '#aabbcc', 'variants' => ['widths' => [360, 1280], 'formats' => ['webp', 'jpg']], 'basename' => '01890000-0000-7000-8000-0000000000f1'], \JSON_THROW_ON_ERROR)],
        );

        $items = $this->page('/location/'.DetailVenues::MINIMAL_SLUG)->filter('.venue-experts__item');

        self::assertCount(2, $items);
        self::assertCount(0, $items->filter('blockquote, iframe, template'));
        self::assertCount(2, $items->filter('a[tabindex="-1"][aria-hidden="true"] img[alt=""]'));
        self::assertCount(1, $items->eq(0)->filter('.venue-video__play'));
        self::assertCount(0, $items->eq(1)->filter('.venue-video__play'));
        self::assertSame('mit-video', $items->eq(0)->filter('.venue-experts__link')->text());
    }

    public function test_a_gratis_profile_shows_twelve_similar_venues(): void
    {
        $venue = DetailVenues::full($this->em);
        $venue->changePackage(Package::Free, $venue->award());
        $this->em->flush();
        for ($i = 1; $i <= 13; ++$i) {
            DetailVenues::minimal('andere-location-'.$i, 'Andere Location '.$i);
        }

        $crawler = $this->page('/location/'.DetailVenues::FULL_SLUG);

        // Ähnliche Locations: 12 cards, linking to the detail pages, and "Alle Locations".
        self::assertSelectorTextContains('.similar-venues h2', 'Ähnliche Locations');
        self::assertCount(12, $crawler->filter('.similar-venues .similar-card'));
        self::assertSelectorExists('.similar-venues .similar-card a[href^="/location/andere-location-"]');
        self::assertSelectorTextContains('.similar-venues__all', 'Alle Locations');
        self::assertSame('/locations', $crawler->filter('.similar-venues__all')->attr('href'));
        self::assertCount(12, $crawler->filter('.similar-venues .similar-card .card-facts'));
    }

    /**
     * #71 Done when: a Gratis profile's HTML and JSON-LD hold no phone, e-mail or website, and the
     * inquiry form stays; the same venue on Standard shows them, with a followed website link.
     */
    public function test_a_gratis_profile_hides_contact_rooms_and_faq_and_standard_shows_them(): void
    {
        $venue = DetailVenues::withPricesAndLists($this->em, DetailVenues::full($this->em));
        $venue->changePackage(Package::Free, null);
        $this->em->flush();
        DetailVenues::minimal('andere-location-1', 'Andere Location 1');

        $crawler = $this->page('/location/'.DetailVenues::FULL_SLUG);

        $html = (string) $this->client->getResponse()->getContent();
        $jsonLd = $crawler->filter('script[type="application/ld+json"]')->each(static fn (Crawler $script): string => $script->text());
        self::assertNotSame([], $jsonLd);
        foreach ([$html, ...$jsonLd] as $i => $text) {
            self::assertStringNotContainsString(DetailVenues::FULL_PHONE, $text, (string) $i);
            self::assertStringNotContainsString(PhoneNumber::fromE164(DetailVenues::FULL_PHONE)->display(), $text, (string) $i);
            self::assertStringNotContainsString('441234567', $text, (string) $i);
            self::assertStringNotContainsString('info@seeblick.example', $text, (string) $i);
            self::assertStringNotContainsString('seeblick.example', $text, (string) $i);
            self::assertStringNotContainsString('instagram.com/schloss.seeblick', $text, (string) $i);
        }
        foreach ($jsonLd as $i => $text) {
            // #77 (S19, D5): a Gratis profile's prices and Hochzeitspakete are not in its structured data either.
            self::assertStringNotContainsString('priceRange', $text, (string) $i);
            self::assertStringNotContainsString('makesOffer', $text, (string) $i);
            self::assertStringNotContainsString('Ganztag', $text, (string) $i);
        }
        self::assertStringNotContainsString('/telefon', $html);
        self::assertStringNotContainsString('mailto:info@', $html);
        self::assertSelectorNotExists('#kontakt');
        self::assertCount(1, $crawler->filter('#anfrage form'), 'the inquiry form stays on every profile');
        self::assertSelectorNotExists('.venue-faq');
        self::assertStringNotContainsString('Häufige Fragen', $html);
        self::assertStringNotContainsString('FAQPage', $html);
        self::assertSelectorNotExists('.venue-rooms');
        self::assertStringNotContainsString('Rittersaal', $html);
        self::assertSelectorNotExists('.venue-documents');
        self::assertCount(1, $crawler->filter('#bilder .carousel__slide'), 'one photo');
        self::assertCount(1, $crawler->filter('.similar-venues'), 'a Gratis profile points at other venues');

        $venue->changePackage(Package::Standard, null);
        $this->em->flush();

        $crawler = $this->page('/location/'.DetailVenues::FULL_SLUG);

        self::assertSelectorExists('#kontakt a[data-phone-reveal][href="/location/schloss-seeblick/telefon"]');
        self::assertSelectorExists('#kontakt a[href="mailto:info@seeblick.example"]');
        self::assertSelectorExists('#kontakt a[href="https://seeblick.example"][rel="noopener"]');
        self::assertSelectorExists('#kontakt a[href="https://www.instagram.com/schloss.seeblick"][rel="nofollow noopener"]');
        self::assertSelectorTextContains('#kontakt p.venue-contact__person', 'Anna Muster');
        $jsonLd = implode("\n", $crawler->filter('script[type="application/ld+json"]')->each(static fn (Crawler $script): string => $script->text()));
        self::assertStringContainsString('seeblick.example', $jsonLd, 'sameAs names the website');
        self::assertStringContainsString('"priceRange"', $jsonLd, 'a paid profile marks up its prices (#77)');
        self::assertStringContainsString('"makesOffer"', $jsonLd);
        self::assertStringNotContainsString(DetailVenues::FULL_PHONE, (string) $this->client->getResponse()->getContent(), 'the number stays behind the reveal');
        self::assertCount(1, $crawler->filter('#anfrage form'));
        self::assertSelectorExists('.venue-faq');
        self::assertSelectorExists('.venue-rooms');
        self::assertCount(2, $crawler->filter('.venue-documents a[href$=".pdf"]'));
        self::assertCount(3, $crawler->filter('#bilder .carousel__slide'));
        self::assertSelectorNotExists('.similar-venues');
    }

    /**
     * #96: the hosts' photo shows on every package. On Gratis it is all the Kontakt section holds: no name, no way to
     * get in touch but the inquiry form.
     */
    public function test_a_gratis_profile_shows_the_hosts_photo_and_nothing_else_in_the_contact_section(): void
    {
        $venue = DetailVenues::withHostsPhoto($this->em, DetailVenues::full($this->em));
        $venue->changePackage(Package::Free, null);
        $this->em->flush();

        $crawler = $this->page('/location/'.DetailVenues::FULL_SLUG);

        $photo = $crawler->filter('#kontakt .venue-contact__photo .picture__img');
        self::assertCount(1, $photo);
        self::assertStringContainsString(DetailVenues::HOSTS_PHOTO_ID, (string) $photo->attr('src'));
        self::assertStringStartsWith('Gastgeber von ', (string) $photo->attr('alt'));
        self::assertSame('Deine Gastgeber', $crawler->filter('#kontakt p.venue-contact__person')->text());
        self::assertCount(0, $crawler->filter('#kontakt a, #kontakt ul'));
        self::assertCount(1, $crawler->filter('.venue-nav a[href="#kontakt"]'));
        $html = (string) $this->client->getResponse()->getContent();
        foreach (['Anna Muster', '/telefon', 'mailto:info@', 'seeblick.example', PhoneNumber::fromE164(DetailVenues::FULL_PHONE)->display()] as $contact) {
            self::assertStringNotContainsString($contact, $html, $contact);
        }
    }

    public function test_the_hosts_photo_stands_beside_the_contact_person_in_place_of_the_icon(): void
    {
        DetailVenues::withHostsPhoto($this->em, DetailVenues::full($this->em));

        $crawler = $this->page('/location/'.DetailVenues::FULL_SLUG);

        $person = $crawler->filter('#kontakt p.venue-contact__person');
        self::assertSame('Kontaktperson: Anna Muster', $person->text());
        self::assertCount(1, $person->filter('.venue-contact__photo'));
        self::assertCount(0, $person->filter('.icon'));
        self::assertCount(1, $crawler->filter('#kontakt .venue-contact__list'));
    }

    public function test_the_venues_own_questions_follow_the_generated_ones_and_gratis_hides_them(): void
    {
        $venue = DetailVenues::withFaqEntries($this->em, DetailVenues::full($this->em));
        DetailVenues::minimal('andere-location-1', 'Andere Location 1');

        $crawler = $this->page('/location/'.DetailVenues::FULL_SLUG);

        $questions = $crawler->filter('.venue-faq__item dt')->each(static fn (Crawler $dt): string => $dt->text());
        self::assertCount(9, $questions);
        self::assertSame('Gibt es Parkplätze bei Schloss Seeblick?', $questions[6], 'the generated questions come first');
        self::assertSame(['Gibt es Parkplätze?', 'Dürfen Hunde mit?'], \array_slice($questions, 7), 'then the own ones, by position');
        $answers = $crawler->filter('.venue-faq__item dd');
        self::assertSame('Ja, an der Leine.', $answers->last()->text());
        self::assertMatchesRegularExpression('~^Ja, 40 vor dem Haus\.<br ?/?>\s*Sie sind gratis\.$~', trim($answers->eq(7)->html()), 'a line break shows as <br>');
        self::assertSame('Tageslicht?', $crawler->filter('.venue-faq__list > div')->last()->filter('dt')->text(), 'the daylight row stays last');

        // By SQL: each request reboots the kernel, which clears the entity manager and detaches $venue.
        $this->em->getConnection()->executeStatement("UPDATE venues SET package = 'free' WHERE id = ?", [$venue->id()]);

        $this->page('/location/'.DetailVenues::FULL_SLUG);

        self::assertSelectorNotExists('.venue-faq');
        self::assertStringNotContainsString('Dürfen Hunde mit?', (string) $this->client->getResponse()->getContent());

        $this->em->getConnection()->executeStatement("UPDATE venues SET package = 'standard' WHERE id = ?", [$venue->id()]);

        $crawler = $this->page('/location/'.DetailVenues::FULL_SLUG);

        self::assertSame('Dürfen Hunde mit?', $crawler->filter('.venue-faq__item dt')->last()->text());
    }

    public function test_headers_are_publicly_cacheable_without_session(): void
    {
        DetailVenues::minimal();

        $this->page('/location/'.DetailVenues::MINIMAL_SLUG);
        $this->assertPublicCache();
    }

    public function test_a_minimal_venue_hides_its_empty_sections(): void
    {
        // Standard, so the FAQ shows (a Gratis profile hides it, #71) and no "Ähnliche Locations" can.
        DetailVenues::minimal()->changePackage(Package::Standard, null);
        $this->em->flush();

        $crawler = $this->page('/location/'.DetailVenues::MINIMAL_SLUG);

        self::assertSame(['#beschreibung', '#standort'], $crawler->filter('.venue-nav a')->each(static fn (Crawler $a): string => (string) $a->attr('href')));
        self::assertSelectorNotExists('#bilder');
        self::assertSelectorNotExists('.venue-hero');
        self::assertSelectorNotExists('button[commandfor="venue-gallery"]');
        self::assertSelectorNotExists('#venue-gallery');
        self::assertSelectorNotExists('[fetchpriority="high"]');
        self::assertSelectorNotExists('h1 .badge');
        self::assertSelectorNotExists('#bewertung');
        self::assertSelectorNotExists('.venue-rating');
        self::assertSelectorNotExists('.venue-facts');
        self::assertSelectorNotExists('.venue-rooms');
        self::assertSame(
            ['Wie viele Gäste passen in Gartenhaus Minimal?', 'Wo liegt Gartenhaus Minimal?'],
            $crawler->filter('.venue-faq__item dt')->each(static fn (Crawler $dt): string => $dt->text()),
        );
        self::assertSelectorTextSame('.venue-faq__item dd', 'Bis 80 Gäste.');
        self::assertSelectorNotExists('.venue-faq__daylight');
        self::assertSelectorNotExists('#kontakt');
        self::assertSelectorNotExists('.venue-documents');
        self::assertSelectorNotExists('.venue-reviews');
        self::assertSelectorNotExists('.similar-venues');
        self::assertSelectorNotExists('.venue-location__distances');
        self::assertSelectorTextContains('#standort', DetailVenues::town('Bern')->zip().' Bern');
        self::assertSame(['80 Personen'], $crawler->filter('.venue-head__facts li')->each(static fn (Crawler $li): string => $li->text()));
        self::assertSame('Gartenhaus Minimal in Bern: Hochzeitslocation für bis zu 80 Gäste. Jetzt Fotos ansehen und anfragen. Ein kleines Gartenhaus.', $crawler->filter('meta[name="description"]')->attr('content'));
        self::assertSelectorTextContains('.venue-head__description', 'Ein kleines Gartenhaus.');
        $this->assertNoEmptyHeadings($crawler);
    }

    /** #90: the ideal range stands right after the capacity; equal numbers give the short sentence. */
    public function test_the_head_shows_the_ideal_guest_range(): void
    {
        $venue = DetailVenues::minimal();
        foreach ([[60, 90, 'Ideal für 60 bis 90 Gäste'], [80, 80, 'Ideal für 80 Gäste']] as [$min, $max, $sentence]) {
            $venue->changeCapacity(150, 30, $min, $max);
            $this->em->flush();

            $facts = $this->page('/location/'.DetailVenues::MINIMAL_SLUG)->filter('.venue-head__facts li')->each(static fn (Crawler $li): string => $li->text());

            self::assertSame(['30 - 150 Personen', $sentence], $facts);
        }
    }

    public function test_the_food_options_the_kitchen_and_a_furniture_partner_show(): void
    {
        DetailVenues::withFoodAndFurniture($this->em, DetailVenues::full($this->em));

        $crawler = $this->page('/location/'.DetailVenues::FULL_SLUG);

        $wedding = $crawler->filter('.venue-wedding')->text();
        foreach (DetailVenues::FOOD_LABELS as $label) {
            self::assertStringContainsString($label, $wedding);
        }
        self::assertStringContainsString('Eigene Küche', $crawler->filter('.venue-facts')->text());
        self::assertSame('Mobiliar', $crawler->filter('.venue-partner__category')->text());
        self::assertSame('Stuhl und Tisch', $crawler->filter('.venue-partner__name')->text());
    }

    public function test_a_venue_with_no_place_renders_without_a_location(): void
    {
        DetailVenues::withoutPlace();
        DetailVenues::minimal();

        $crawler = $this->page('/location/wiesenhof-ohne-ort');

        self::assertSame('Wiesenhof Ohne Ort – Hochzeitslocation', $crawler->filter('title')->text());
        self::assertCount(0, $crawler->filter('#standort'));
        self::assertCount(0, $crawler->filter('.venue-nav a[href="#standort"]'));
        self::assertCount(0, $crawler->filter('.venue-head__place'));
        self::assertSame('Wiesenhof Ohne Ort', $crawler->filter('[data-share-title]')->attr('data-share-title'));
        self::assertCount(1, $crawler->filter('.similar-venues .similar-card'));
    }

    public function test_a_canton_only_venue_names_its_canton(): void
    {
        DetailVenues::inCantonOnly();

        $crawler = $this->page('/location/scheune-nur-kanton');

        self::assertSame('Scheune Nur Kanton – Hochzeitslocation im Kanton Zürich', $crawler->filter('title')->text());
        self::assertSelectorTextSame('.venue-head__place', 'Kanton Zürich');
        self::assertCount(0, $crawler->filter('#standort'));
        self::assertSame('Scheune Nur Kanton im Kanton Zürich', $crawler->filter('[data-share-title]')->attr('data-share-title'));
    }

    public function test_a_liechtenstein_venue_is_named_without_kanton(): void
    {
        DetailVenues::inCantonOnly('remise-vaduz', 'Remise Vaduz', 'li');

        $crawler = $this->page('/location/remise-vaduz');

        self::assertSame('Remise Vaduz – Hochzeitslocation in Liechtenstein', $crawler->filter('title')->text());
        self::assertSelectorTextSame('.venue-head__place', 'Liechtenstein');
        self::assertSame('Remise Vaduz in Liechtenstein', $crawler->filter('[data-share-title]')->attr('data-share-title'));
        self::assertStringNotContainsString('Kanton Liechtenstein', (string) $this->client->getResponse()->getContent());
    }

    public function test_a_region_only_venue_shows_the_text_verbatim(): void
    {
        DetailVenues::inRegionOnly($this->em, 'Schweizweit');

        $crawler = $this->page('/location/remise-nur-region');

        self::assertSame('Remise Nur Region – Hochzeitslocation', $crawler->filter('title')->text());
        self::assertSelectorTextSame('.venue-head__place', 'Schweizweit');
        self::assertSame('Remise Nur Region', $crawler->filter('[data-share-title]')->attr('data-share-title'));
    }

    public function test_distances_alone_keep_the_location_section_without_an_address(): void
    {
        $venue = DetailVenues::withoutPlace();
        $venue->changeDistances('0.9', 'Bahnhof Beispiel', null, null, null, null);
        $this->em->flush();

        $crawler = $this->page('/location/wiesenhof-ohne-ort');

        self::assertCount(1, $crawler->filter('#standort'));
        self::assertCount(1, $crawler->filter('.venue-nav a[href="#standort"]'));
        self::assertCount(0, $crawler->filter('.venue-location__address'));
        self::assertSelectorTextContains('.venue-location__distances', 'Bahnhof Beispiel');
    }

    public function test_the_wedding_section_shows_every_fact(): void
    {
        DetailVenues::full($this->em);

        $crawler = $this->page('/location/'.DetailVenues::FULL_SLUG);

        self::assertSelectorTextSame('.venue-wedding h2', 'Hochzeit');
        self::assertSame(
            ['Preisniveau', 'Ambiente', 'Kapazität', 'Trauung', 'Party und Sperrstunde', 'Ausstattung', 'Catering', 'Essen', 'Nutzung', 'Sprachen'],
            $crawler->filter('.venue-wedding dt')->each(static fn (Crawler $dt): string => $dt->text()),
        );
        self::assertSame(
            [
                'Mittel',
                'Romantisch am Wasser',
                "1'500 Stehplätze",
                'Freie Trauung drinnen',
                'Mit Einschränkung Sperrstunde 02:00 Uhr Musik im Saal bis 2 Uhr.',
                'Tanzfläche',
                'Hauseigen oder eigener Caterer',
                'Vegetarisch Glutenfrei',
                'Exklusiv (nur deine Hochzeit)',
                'Deutsch Englisch',
            ],
            $crawler->filter('.venue-wedding dd')->each(static fn (Crawler $dd): string => $dd->text()),
        );
        self::assertSelectorExists('.venue-facts + .venue-wedding');
        $instagram = $crawler->filter('#kontakt a[href="https://www.instagram.com/schloss.seeblick"]');
        self::assertCount(1, $instagram);
        self::assertSame('Instagram', $instagram->text());
        self::assertSame('nofollow noopener', $instagram->attr('rel'));
        self::assertSame('_blank', $instagram->attr('target'));
    }

    /**
     * #83: the numbers beside their ticks. Zapfengeld (a Standard field) shows from Standard, catering, rooms on site
     * and parking on every package; no struck label (Geeignet für, Mobiliar, Dienstleister, Öffnungszeiten) renders.
     */
    public function test_the_wedding_section_shows_the_numbers_of_form_cleanup(): void
    {
        $venue = DetailVenues::withFormCleanup($this->em, DetailVenues::full($this->em));

        $crawler = $this->page('/location/'.DetailVenues::FULL_SLUG);

        $rows = [];
        $crawler->filter('.venue-wedding .venue-facts__row')->each(static function (Crawler $row) use (&$rows): void {
            $rows[$row->filter('dt')->text()] = $row->filter('dd')->text();
        });
        self::assertSame('40 Parkplätze (gratis)', $rows['Parkplätze']);
        self::assertSame('Zimmer vor Ort: 12', $rows['Übernachtung']);
        self::assertSame('Hauseigen oder eigener Caterer', $rows['Catering']);
        self::assertSame('CHF 15 pro Flasche', $rows['Zapfengeld']);
        self::assertSame(['Ausstattung', 'Parkplätze', 'Übernachtung'], \array_slice(array_keys($rows), 5, 3), 'parking and rooms follow Ausstattung');
        self::assertSame(['Catering', 'Zapfengeld', 'Essen'], \array_slice(array_keys($rows), 8, 3), 'catering and Zapfengeld precede Essen');
        foreach (['Geeignet für', 'Mobiliar', 'Dienstleister', 'Öffnungszeiten', 'Sitzplätze'] as $struck) {
            self::assertStringNotContainsString($struck, $crawler->filter('main')->text(), $struck.' was struck in #83');
        }
        self::assertSame('Ja, du kannst vor Ort übernachten, es gibt 12 Zimmer.', $this->faqAnswer($crawler, 'Kann man in Schloss Seeblick übernachten?'));
        self::assertSame('Ja, es gibt 40 Parkplätze. Die Parkplätze sind gratis. 100 Parkplätze (kostenlos)', $this->faqAnswer($crawler, 'Gibt es Parkplätze bei Schloss Seeblick?'));

        $venue->changePackage(Package::Free, null);
        $venue->describeParking(1, false);
        $this->em->flush();

        $crawler = $this->page('/location/'.DetailVenues::FULL_SLUG);

        $labels = $crawler->filter('.venue-wedding dt')->each(static fn (Crawler $dt): string => $dt->text());
        self::assertNotContains('Zapfengeld', $labels, 'a Standard field');
        self::assertStringNotContainsString('Zapfengeld', $crawler->filter('.venue-wedding')->text(), 'nor its tick');
        self::assertContains('Catering', $labels);
        self::assertSelectorTextContains('.venue-wedding', '1 Parkplatz (kostenpflichtig)');
        self::assertSelectorTextContains('.venue-wedding', 'Zimmer vor Ort: 12');
    }

    public function test_a_room_without_daylight_says_so(): void
    {
        $venue = DetailVenues::full($this->em);
        $this->em->getConnection()->executeStatement('UPDATE rooms SET daylight = FALSE WHERE venue_id = ?', [$venue->id()]);

        $crawler = $this->page('/location/'.DetailVenues::FULL_SLUG);

        self::assertSelectorTextContains('#room-1-facts', 'Ohne Tageslicht');
        self::assertSelectorExists('button[commandfor="room-2-facts"]', 'a known "no" opens the Eckdaten of the cellar too');
        self::assertSelectorTextSame('.venue-faq__daylight dd', 'Nein');
    }

    private function faqAnswer(Crawler $crawler, string $question): ?string
    {
        foreach ($crawler->filter('.venue-faq__item') as $item) {
            $row = new Crawler($item);
            if ($row->filter('dt')->text() === $question) {
                return $row->filter('dd')->text();
            }
        }

        return null;
    }

    public function test_a_venue_that_is_no_apero_location_has_no_apero_line(): void
    {
        DetailVenues::minimal(mainKind: VenueKind::Hall);

        $crawler = $this->page('/location/'.DetailVenues::MINIMAL_SLUG);

        self::assertSame(['Hochzeitssaal & Eventlokal', '80 Personen'], $crawler->filter('.venue-head__facts li')->each(static fn (Crawler $li): string => $li->text()));
        self::assertSame(['Art'], $crawler->filter('.venue-facts dt')->each(static fn (Crawler $dt): string => $dt->text()));
        self::assertSame(['Hochzeitssaal & Eventlokal'], $crawler->filter('.venue-facts dd li')->each(static fn (Crawler $li): string => $li->text()));
        self::assertCount(1, $crawler->filter('.venue-facts dl'));
    }

    public function test_the_wedding_section_shows_only_known_facts(): void
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage(Package::Standard, null); // the Preisniveau is a price (#77, D1)
        $venue->changePriceLevel(PriceLevel::Exclusive);
        $venue->describePartyRules(null, false, null, null);
        $this->em->flush();

        $crawler = $this->page('/location/'.DetailVenues::MINIMAL_SLUG);

        self::assertSame(['Preisniveau', 'Party und Sperrstunde'], $crawler->filter('.venue-wedding dt')->each(static fn (Crawler $dt): string => $dt->text()));
        self::assertSame(['Exklusiv', 'Keine Sperrstunde'], $crawler->filter('.venue-wedding dd')->each(static fn (Crawler $dd): string => $dd->text()));
        self::assertSelectorNotExists('.venue-wedding .venue-facts__values');
    }

    /**
     * @return iterable<string, array{?bool, ?string, string}>
     */
    public static function curfews(): iterable
    {
        yield 'a curfew with a time' => [true, '02:00', 'Ja Sperrstunde 02:00 Uhr'];
        yield 'midnight' => [true, '00:00', 'Ja Sperrstunde 00:00 Uhr'];
        yield 'a curfew at an unknown time' => [true, null, 'Ja Sperrstunde vorhanden'];
        yield 'no curfew' => [false, null, 'Ja Keine Sperrstunde'];
        yield 'unknown' => [null, null, 'Ja'];
    }

    #[DataProvider('curfews')]
    public function test_the_curfew_line(?bool $hasCurfew, ?string $time, string $expected): void
    {
        $venue = DetailVenues::minimal();
        $venue->describePartyRules(PartyAllowed::Yes, $hasCurfew, null === $time ? null : new \DateTimeImmutable('1970-01-01 '.$time), null);
        $this->em->flush();

        $crawler = $this->page('/location/'.DetailVenues::MINIMAL_SLUG);

        self::assertSame($expected, $crawler->filter('.venue-wedding dd')->text());
    }

    public function test_a_venue_without_facts_has_no_wedding_section(): void
    {
        DetailVenues::minimal();

        $crawler = $this->page('/location/'.DetailVenues::MINIMAL_SLUG);

        self::assertCount(0, $crawler->filter('.venue-wedding'));
        self::assertCount(0, $crawler->filter('a[href*="instagram"]'));
    }

    /**
     * @return iterable<string, array{string, ?string}> stored value, expected link (null: no link)
     */
    public static function storedInstagram(): iterable
    {
        // The old `UrlType` field stored a handle typed with or without `@` like this.
        yield 'handle' => ['https://remiserebhalde', 'https://www.instagram.com/remiserebhalde'];
        yield '@handle' => ['https://@remiserebhalde', 'https://www.instagram.com/remiserebhalde'];
        yield 'profile URL' => ['https://instagram.com/remiserebhalde/?hl=de', 'https://www.instagram.com/remiserebhalde'];
        yield 'garbage: another site' => ['https://www.remiserebhalde.ch', null];
        yield 'garbage: a post' => ['https://www.instagram.com/p/C0abc123/', null];
    }

    /** Existing rows link right at render time, without a data migration; one that names no profile has no link (#45 F-m3). */
    #[DataProvider('storedInstagram')]
    public function test_a_stored_instagram_links_the_profile_or_nothing(string $stored, ?string $expected): void
    {
        $venue = DetailVenues::full($this->em);
        $this->em->flush();
        $this->connection->executeStatement('UPDATE venues SET instagram = ? WHERE id = ?', [$stored, $venue->id()]);

        $crawler = $this->page('/location/'.DetailVenues::FULL_SLUG);

        $links = $crawler->filter('#kontakt a[data-stats-click="instagram"]')->each(static fn (Crawler $a): string => (string) $a->attr('href'));
        self::assertSame(null === $expected ? [] : [$expected], $links);
        self::assertStringNotContainsString($stored, (string) $this->client->getResponse()->getContent());
    }

    public function test_retired_reviews_still_in_the_database_are_not_shown(): void
    {
        $venue = DetailVenues::minimal();
        // #53: the rows stay until the drop migration, but no page reads them.
        VenueReviewFactory::createOne(['venue' => $venue, 'firstName' => 'Lea', 'reviewedMonth' => new \DateTimeImmutable('2024-11-01')]);

        $crawler = $this->page('/location/'.DetailVenues::MINIMAL_SLUG);

        self::assertSame(['#beschreibung', '#standort'], $crawler->filter('.venue-nav a')->each(static fn (Crawler $a): string => (string) $a->attr('href')));
        self::assertCount(0, $crawler->filter('#bewertung, .venue-reviews, .venue-review'));
        self::assertStringNotContainsString('Lea', (string) $this->client->getResponse()->getContent());
    }

    public function test_an_old_slug_redirects_permanently(): void
    {
        $venue = DetailVenues::minimal();
        VenueSlugHistoryFactory::createOne(['venue' => $venue, 'slug' => 'altes-gartenhaus']);

        $this->client->request('GET', '/location/altes-gartenhaus');

        self::assertResponseStatusCodeSame(301);
        self::assertResponseRedirects('/location/'.DetailVenues::MINIMAL_SLUG, 301);
        $this->assertPublicCache();
    }

    public function test_unknown_and_garbage_slugs_are_not_found(): void
    {
        DetailVenues::minimal();

        $this->client->request('GET', '/location/gibt-es-nicht');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/location/Foo%20Bar');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/location/-kaputt-');
        self::assertResponseStatusCodeSame(404);
    }

    public function test_an_unpublished_venue_is_gone(): void
    {
        $venue = DetailVenues::minimal();
        VenueSlugHistoryFactory::createOne(['venue' => $venue, 'slug' => 'altes-gartenhaus']);
        $venue->unpublish();
        $this->em->flush();

        $this->client->request('GET', '/location/'.DetailVenues::MINIMAL_SLUG);
        self::assertResponseStatusCodeSame(410);

        $this->client->request('GET', '/location/altes-gartenhaus');
        self::assertResponseStatusCodeSame(410);
    }

    public function test_a_venue_without_a_german_translation_is_not_reachable(): void
    {
        // No `de` translation row means no German slug to match: 404 (its history slugs give 410).
        $venue = VenueFactory::createOne(['town' => DetailVenues::town('Bern')]);
        VenueTranslationFactory::createOne(['venue' => $venue, 'locale' => 'fr', 'slug' => 'maison-sans-allemand']);

        $this->client->request('GET', '/location/maison-sans-allemand');
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * The BreadcrumbList's items as `{name, item?}`, in position order.
     *
     * @return list<array<string, mixed>>
     */
    private function breadcrumbListItems(Crawler $crawler): array
    {
        foreach ($crawler->filter('script[type="application/ld+json"]') as $script) {
            $data = json_decode((string) $script->textContent, true, 512, \JSON_THROW_ON_ERROR);
            if (\is_array($data) && 'BreadcrumbList' === ($data['@type'] ?? null) && \is_array($data['itemListElement'] ?? null)) {
                return array_values(array_map(
                    static fn (array $item): array => array_diff_key($item, ['@type' => true, 'position' => true]),
                    $data['itemListElement'],
                ));
            }
        }
        self::fail('No BreadcrumbList on the page.');
    }

    /**
     * @return list<string>
     */
    private function headBadges(Crawler $crawler): array
    {
        return $crawler->filter('h1 .badge')->each(static fn (Crawler $badge): string => $badge->text());
    }

    private function page(string $uri): Crawler
    {
        $crawler = $this->client->request('GET', $uri);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function assertPublicCache(): void
    {
        $response = $this->client->getResponse();
        $cacheControl = (string) $response->headers->get('Cache-Control');
        self::assertStringContainsString('public', $cacheControl);
        self::assertStringContainsString('s-maxage=86400', $cacheControl);
        self::assertStringContainsString('stale-while-revalidate=86400', $cacheControl);
        self::assertStringContainsString('stale-if-error=86400', $cacheControl);
        self::assertStringNotContainsString('private', $cacheControl);
        self::assertFalse($response->headers->has('Set-Cookie'));
        self::assertSame([], $response->headers->getCookies());
    }

    private function assertNoEmptyHeadings(Crawler $crawler): void
    {
        foreach ($crawler->filter('h1, h2, h3') as $heading) {
            self::assertNotSame('', trim($heading->textContent), 'Empty heading.');
        }
    }
}
