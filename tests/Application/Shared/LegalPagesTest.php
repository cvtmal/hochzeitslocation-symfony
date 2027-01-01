<?php

declare(strict_types=1);

namespace App\Tests\Application\Shared;

use App\Favorites\ValueObject\MerklisteCookie;
use App\Shared\Controller\LegalController;
use App\Shared\Extension\TermsBlock;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Cms\ResetsContentBlocks;
use App\Tests\Support\Venues\DetailVenues;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * Impressum and Datenschutz (#18): the Q5 facts verbatim, cached like every public page, linked
 * from the footer, and a text that names nothing the site does not do. AGB (#81): the staff text
 * of the `legal.terms` block, or its placeholder.
 */
final class LegalPagesTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use ResetsContentBlocks;

    private const array PAGES = ['/impressum', '/datenschutz', '/agb'];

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
        $this->resetContentBlocks();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        $this->resetContentBlocks();
        parent::tearDown();
    }

    public function test_the_impressum_shows_the_operator_exactly(): void
    {
        $crawler = $this->page('/impressum');

        $text = $crawler->filter('main')->text();
        foreach (['Pick n Roll GmbH', 'Sonneggstrasse 61', '8006 Zürich', 'UID-Nr.: CHE-134.034.546 MWST', 'hallo@hochzeitslocation.ch'] as $fact) {
            self::assertStringContainsString($fact, $text);
        }
        self::assertCount(1, $crawler->filter('main a[href="mailto:hallo@hochzeitslocation.ch"]'));
        self::assertCount(0, $crawler->filter('main a[href^="tel:"]'));
    }

    public function test_the_impressum_credits_the_geodata_sources(): void
    {
        // #85, P-11: the distances and the pin map use swisstopo, BAV, ASTRA and BAZL data.
        $crawler = $this->page('/impressum');

        self::assertSame(
            'Datenquellen: © swisstopo, öV-Haltestellen Bundesamt für Verkehr BAV, Bundesamt für Strassen ASTRA, Bundesamt für Zivilluftfahrt BAZL',
            $crawler->filter('main .legal__section')->last()->text(),
        );
    }

    public function test_the_datenschutz_page_has_every_section(): void
    {
        $crawler = $this->page('/datenschutz');

        self::assertSame([
            'Verantwortliche Stelle',
            'Anfragen an eine Location',
            'Kontakte von Locations',
            'Merkliste und Cookie',
            'Statistik',
            'Schutz vor Missbrauch',
            'Hosting und Datenbank',
            'Karten und Bewertungen von Google Maps',
            'Videos von YouTube und Vimeo',
            'Links zu anderen Anbietern',
            'Interner Bereich',
            'Deine Rechte',
        ], $crawler->filter('main h2')->each(static fn (Crawler $h2): string => $h2->text()));
        self::assertStringContainsString('Pick n Roll GmbH', $crawler->filter('main address')->text());
    }

    public function test_both_pages_are_cacheable_indexable_and_set_no_cookie(): void
    {
        foreach (self::PAGES as $path) {
            $crawler = $this->page($path);
            $response = $this->client->getResponse();

            $cacheControl = (string) $response->headers->get('Cache-Control');
            foreach (['public', 's-maxage=86400', 'stale-while-revalidate=86400', 'stale-if-error=86400'] as $directive) {
                self::assertStringContainsString($directive, $cacheControl, $path);
            }
            self::assertFalse($response->headers->has('Set-Cookie'), $path);
            self::assertCount(1, $crawler->filter('h1'), $path);
            self::assertSame('http://localhost'.$path, $crawler->filter('link[rel="canonical"]')->attr('href'));
            self::assertNotSame('', trim((string) $crawler->filter('meta[name="description"]')->attr('content')), $path);
            self::assertCount(0, $crawler->filter('meta[name="robots"]'), $path);
        }
    }

    public function test_the_footer_links_both_pages_everywhere(): void
    {
        DetailVenues::full($this->em);

        foreach (['/', '/locations', '/location/'.DetailVenues::FULL_SLUG, ...self::PAGES] as $path) {
            $crawler = $this->page($path);

            $links = $crawler->filter('footer nav.footer-legal a')->each(static fn (Crawler $a): string => $a->text().' '.$a->attr('href'));
            self::assertSame(['Impressum /impressum', 'Datenschutz /datenschutz', 'AGB /agb'], $links, $path);
        }
    }

    public function test_the_agb_page_shows_a_placeholder_until_staff_write_the_terms(): void
    {
        $crawler = $this->page('/agb');

        self::assertSame('Allgemeine Geschäftsbedingungen', $crawler->filter('main h1')->text());
        self::assertSame('AGB | Hochzeitslocation', $crawler->filter('title')->text());
        self::assertStringContainsString('Unsere Allgemeinen Geschäftsbedingungen folgen in Kürze.', $crawler->filter('main')->text());
    }

    public function test_the_agb_page_shows_the_staff_terms_once_saved(): void
    {
        $this->connection->insert('content_blocks', ['key' => TermsBlock::KEY, 'locale' => 'de', 'body_markdown' => "# Geltungsbereich\n\nDiese **AGB** gelten für alle Einträge.", 'updated_at' => '2026-12-13 08:00:00+00']);

        $crawler = $this->page('/agb');

        self::assertSame(['Geltungsbereich'], $crawler->filter('main h2')->each(static fn (Crawler $h2): string => $h2->text()));
        self::assertCount(1, $crawler->filter('h1'));
        self::assertCount(1, $crawler->filter('main strong'));
        self::assertStringContainsString('Diese AGB gelten für alle Einträge.', $crawler->filter('main')->text());
        self::assertStringNotContainsString('folgen in Kürze', $crawler->filter('main')->text());
    }

    public function test_the_datenschutz_page_covers_the_contacts_of_locations(): void
    {
        $text = $this->page('/datenschutz')->filter('main')->text();

        self::assertStringContainsString('Wenn du für eine Location arbeitest, bearbeiten wir deine geschäftlichen Kontaktdaten', $text);
        self::assertStringContainsString('um die Zusammenarbeit mit den Locations zu pflegen', $text);
        self::assertStringContainsString('Verlangst du die Löschung, löschen wir sie früher', $text);
        // The request form of the price page (#67) feeds the same customer file.
        self::assertStringContainsString('über das Formular auf der Seite «Für Locations» schreibst, speichern wir deine Angaben', $text);
        // The confirmation of an offer behind a personal link (#124).
        self::assertStringContainsString('ein Angebot von uns bestätigst, speichern wir den Zeitpunkt und deine Angaben', $text);
        // The partner form on /backlink (#84): what /partner shows and the nightly link check.
        self::assertStringContainsString('Formular auf der Seite «Backlink» als Partner meldest', $text);
        self::assertStringContainsString('deine E-Mail-Adresse sehen nur wir', $text);
        self::assertStringContainsString('Jede Nacht rufen wir die angegebene Website einmal auf', $text);
        // The questionnaire behind a personal link (#98).
        self::assertStringContainsString('über einen persönlichen Link von uns einen Fragebogen ausfüllst, speichern wir deine Antworten', $text);
        // Its photos (#102) and videos (#105).
        self::assertStringContainsString('Lädst du dein Autorenbild, Fotos oder Videos hoch, speichern wir auch diese Dateien; sie sind nicht öffentlich', $text);
    }

    public function test_the_datenschutz_page_names_the_inquiry_to_several_locations(): void
    {
        $text = $this->page('/datenschutz')->filter('main')->text();

        // /anfrage (#74) sends one inquiry to each chosen Location and one confirmation.
        self::assertStringContainsString('Fragst du mehrere Locations auf einmal an, geht dieselbe Anfrage an jede ausgewählte Location', $text);
    }

    public function test_the_datenschutz_page_explains_the_statistics_and_how_to_refuse(): void
    {
        $text = $this->page('/datenschutz')->filter('main')->text();

        self::assertStringContainsString('Wir zählen ohne Cookies und ohne Drittanbieter', $text);
        self::assertStringContainsString('Deine IP-Adresse speichern wir nicht', $text);
        // stats.js sends nothing when navigator.globalPrivacyControl is set (#47).
        self::assertStringContainsString('Global Privacy Control, zählen wir nichts', $text);
    }

    public function test_the_retention_follows_the_purge_parameter(): void
    {
        $months = self::getContainer()->getParameter('inquiries.retention_months');
        self::assertSame(12, $months);

        self::assertStringContainsString('löschen sie 12 Monate nach dem Eingang', $this->page('/datenschutz')->filter('main')->text());
    }

    public function test_the_cookie_lifetime_is_the_merkliste_cookie_s_and_says_up_to(): void
    {
        self::assertSame(MerklisteCookie::MAX_AGE_SECONDS, LegalController::MERKLISTE_DAYS * 86400);

        $text = $this->page('/datenschutz')->filter('main')->text();

        self::assertStringContainsString('bis zu 400 Tage', $text);
        self::assertDoesNotMatchRegularExpression('/(?<!bis zu )400 Tage/', $text);
    }

    public function test_no_page_names_a_service_the_site_does_not_use_or_shows_a_marker(): void
    {
        foreach (self::PAGES as $path) {
            $html = (string) $this->page($path)->html();

            foreach (['Google Analytics', 'Google Fonts', 'Mailchimp', 'TODO'] as $word) {
                self::assertStringNotContainsString($word, $html, $path.': '.$word);
            }
        }
    }

    public function test_google_maps_is_explained_because_the_detail_page_links_to_it(): void
    {
        $text = $this->page('/datenschutz')->filter('main')->text();

        self::assertStringContainsString('Google Maps', $text);
        // The page quotes #15's button and link labels, so it must follow them when they change.
        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);
        $load = $translator->trans('detail.location.map.load', [], 'venues', 'de');
        $open = $translator->trans('detail.location.map.open', [], 'venues', 'de');
        self::assertStringContainsString('erst, wenn du auf «'.$load.'» klickst', $text);
        self::assertStringContainsString('«'.$open.'»', $text);
    }

    public function test_the_near_me_page_is_named_in_the_google_maps_section(): void
    {
        $text = $this->page('/datenschutz')->filter('main')->text();
        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        // #52 (Q6): the sentence quotes the nav link and the button, so it must follow them.
        self::assertStringContainsString('«'.$translator->trans('nearby.nav', [], 'search', 'de').'»', $text);
        self::assertStringContainsString('«'.$translator->trans('nearby.geo.button', [], 'search', 'de').'»', $text);
        self::assertStringContainsString('sofort beim Aufruf', $text);
        self::assertStringContainsString('Server-Protokollen', $text);
    }

    public function test_the_region_pages_map_is_named_in_the_google_maps_section(): void
    {
        $text = $this->page('/datenschutz')->filter('main')->text();
        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        self::assertStringContainsString('die Seiten der Regionen', $text);
        self::assertStringContainsString('wenn du auf «'.$translator->trans('landing.map.show', [], 'search', 'de').'» tippst', $text);
    }

    public function test_the_google_rating_is_explained_and_the_map_clause_names_only_the_map(): void
    {
        $text = $this->page('/datenschutz')->filter('main')->text();

        // #53: the detail page's rating loads on view, so "nothing before the click" now speaks of the map only.
        self::assertStringContainsString('Die Karte laden wir erst, wenn du auf «Karte laden» klickst; für die Karte wird vorher nichts an Google übertragen.', $text);
        self::assertStringNotContainsString('Vorher wird nichts an Google übertragen.', $text);
        self::assertStringContainsString('Auf der Seite einer Location kann die Google-Bewertung erscheinen', $text);
        self::assertStringContainsString('ohne Klick direkt bei Google, sobald dieser Teil der Seite sichtbar wird', $text);
        self::assertStringContainsString('Wir speichern keine Bewertungen von Google.', $text);
    }

    public function test_the_video_section_quotes_the_detail_page_button(): void
    {
        $text = $this->page('/datenschutz')->filter('main')->text();
        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        // #77: the sentence quotes the video facade's button, so it must follow it; #24.6 and #22: guides and Erfahrungsberichte show videos too.
        self::assertStringContainsString('Auf der Seite einer Location, eines Beitrags oder eines Erfahrungsberichts kann ein Video von YouTube', $text);
        self::assertStringContainsString('Videos von YouTube und Vimeo', $text);
        self::assertStringContainsString('erst, wenn du auf «'.$translator->trans('detail.video.load', [], 'venues', 'de').'» klickst; vorher wird nichts an YouTube oder Vimeo übertragen.', $text);
    }

    private function page(string $path): Crawler
    {
        $crawler = $this->client->request('GET', $path);
        self::assertResponseIsSuccessful($path);

        return $crawler;
    }
}
