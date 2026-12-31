<?php

declare(strict_types=1);

namespace App\Tests\Application\Seo;

use App\Factory\VenueSlugHistoryFactory;
use App\Factory\VenueTranslationFactory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * `venue_markdown`: the detail page's facts as Markdown, answering as `venue_show` does, never
 * with the phone number or the e-mail address, and linked from the detail page.
 */
final class VenueMarkdownTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;

    private const string MD = '/location/'.DetailVenues::FULL_SLUG.'.md';
    private const string HTML_URL = 'http://localhost/location/'.DetailVenues::FULL_SLUG;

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

    public function test_a_venue_answers_with_its_markdown_and_headers(): void
    {
        DetailVenues::full($this->em);

        $this->client->request('GET', self::MD);

        self::assertResponseIsSuccessful();
        $headers = $this->client->getResponse()->headers;
        self::assertSame('text/markdown; charset=UTF-8', $headers->get('Content-Type'));
        self::assertSame('noindex', $headers->get('X-Robots-Tag'));
        self::assertSame('<'.self::HTML_URL.'>; rel="canonical"', $headers->get('Link'));
        self::assertNull($headers->get('Set-Cookie'));

        $body = (string) $this->client->getResponse()->getContent();
        self::assertStringStartsWith("# Schloss Seeblick\n\n", $body);
        self::assertStringEndsWith("\n---\n\nSeite der Location: ".self::HTML_URL."\n", $body);
        self::assertStringNotContainsString("\n\n\n", $body);
        self::assertSame(
            ['## Ausstattung und Eignung', '## Hochzeit', '## Räume', '## Häufige Fragen', '## Standort', '## Kontakt', '## Dokumente'],
            array_values(preg_grep('/^## /', explode("\n", $body)) ?: []),
        );
        self::assertStringContainsString("\n- Schloss & Burg\n- Am See\n- 50 - 300 Personen\n\nErster Absatz über das Schloss.\n\nZweiter Absatz mit dem Park.\n", $body);
        self::assertStringContainsString("\n- **Art:** Schloss & Burg, Villa & Herrenhaus\n- **Lage:** Am See\n- **Stil:** Romantisch\n", $body);
        self::assertStringContainsString("\n- **Apéro-Location:** Ja\n", $body);
        self::assertStringNotContainsString('Gebäudeart', $body);
        self::assertStringContainsString("\n### Rittersaal\n\n", $body);
        self::assertStringContainsString("\n- Bankett (sitzend): 50 - 180 Personen\n", $body);
        self::assertStringContainsString("\n- Seestrasse 1, ", $body);
        self::assertStringContainsString("\n- 0.9 km bis Bahnhof Zürich Stadelhofen\n", $body);
        // Häufige Fragen (#69): the questions of the HTML page and its FAQPage, then the daylight row.
        self::assertStringContainsString("\n- **Wie viele Gäste passen in Schloss Seeblick?** 50–300 Gäste. 1'500 Plätze stehend zum Apéro.\n", $body);
        self::assertStringContainsString("\n- **Ist eigenes Catering in Schloss Seeblick erlaubt?** Ja, neben dem hauseigenen Catering kannst du einen eigenen Caterer mitbringen.\n- **Gibt es Parkplätze bei Schloss Seeblick?** 100 Parkplätze (kostenlos)\n- **Tageslicht?** Ja\n", $body);
        // #83: the room's daylight, the banquet range as its capacity, catering; nothing struck.
        self::assertStringContainsString("\n### Rittersaal\n\n- 50 - 180 Personen\n- Bankett (sitzend): 50 - 180 Personen\n- Apéro, Party (stehend): 300 Personen\n- Fläche: 220 m²\n- Mit Tageslicht\n", $body);
        self::assertStringContainsString("\n- **Catering:** Hauseigen oder eigener Caterer\n", $body);
        foreach (['Geeignet für', 'Dienstleister', 'Öffnungszeiten', 'Sitzplätze', 'Raumhöhe', 'Boden:'] as $struck) {
            self::assertStringNotContainsString($struck, $body);
        }
        self::assertSame(7, preg_match_all('/^- \*\*[^*\n]*Schloss Seeblick[^*\n]*\?\*\* /m', $body));
        self::assertStringContainsString("\n- [Website](https://seeblick.example)\n", $body);
        self::assertStringContainsString("\n- [Instagram](https://www.instagram.com/schloss.seeblick)\n", $body);
        self::assertStringContainsString("\n- [Anfrage über das Formular](".self::HTML_URL."#anfrage)\n", $body);
        // #53: no own rating or reviews, and no Google value in cached text either.
        self::assertStringNotContainsString('Bewertung', $body);
        self::assertStringNotContainsString('Google', $body);
    }

    /** #90: the ideal range as on the page, right after the capacity. */
    public function test_the_twin_shows_the_ideal_guest_range(): void
    {
        $venue = DetailVenues::full($this->em);
        foreach ([[60, 90, 'Ideal für 60 bis 90 Gäste'], [80, 80, 'Ideal für 80 Gäste']] as [$min, $max, $sentence]) {
            $venue->changeCapacity(150, 30, $min, $max);
            $this->em->flush();

            $this->client->request('GET', self::MD);

            self::assertStringContainsString('
- 30 - 150 Personen
- '.$sentence.'

Erster Absatz', (string) $this->client->getResponse()->getContent());
        }
    }

    public function test_the_twin_lists_the_food_options_the_kitchen_and_a_furniture_partner(): void
    {
        DetailVenues::withFoodAndFurniture($this->em, DetailVenues::full($this->em));

        $this->client->request('GET', self::MD);

        $body = (string) $this->client->getResponse()->getContent();
        foreach ([...array_values(DetailVenues::FOOD_LABELS), 'Eigene Küche', 'Mobiliar', 'Stuhl und Tisch'] as $label) {
            self::assertStringContainsString($label, $body);
        }
    }

    /** #83: the twin shows the numbers beside their ticks; Zapfengeld only from Standard, as on the page. */
    public function test_the_twin_shows_the_numbers_of_form_cleanup(): void
    {
        $venue = DetailVenues::withFormCleanup($this->em, DetailVenues::full($this->em));

        $this->client->request('GET', self::MD);

        $body = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString("\n- **Parkplätze:** 40 Parkplätze (gratis)\n", $body);
        self::assertStringContainsString("\n- **Übernachtung:** Zimmer vor Ort: 12\n", $body);
        self::assertStringContainsString("\n- **Catering:** Hauseigen oder eigener Caterer\n- **Zapfengeld:** CHF 15 pro Flasche\n", $body);
        self::assertStringContainsString("\n- **Kann man in Schloss Seeblick übernachten?** Ja, du kannst vor Ort übernachten, es gibt 12 Zimmer.\n", $body);

        $venue->changePackage(Package::Free, null);
        $this->em->flush();
        $this->client->request('GET', self::MD);

        $body = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('Zapfengeld', $body);
        self::assertStringContainsString("\n- **Parkplätze:** 40 Parkplätze (gratis)\n", $body);
    }

    /** #71: the twin follows the package as the page does. */
    public function test_the_twin_lists_the_venues_own_questions_after_the_generated_ones(): void
    {
        DetailVenues::withFaqEntries($this->em, DetailVenues::full($this->em));

        $this->client->request('GET', self::MD);

        self::assertResponseIsSuccessful();
        $body = (string) $this->client->getResponse()->getContent();
        $generated = strpos($body, '- **Gibt es Parkplätze bei Schloss Seeblick?**');
        $own = strpos($body, "\n- **Gibt es Parkplätze?** Ja, 40 vor dem Haus. Sie sind gratis.\n- **Dürfen Hunde mit?** Ja, an der Leine.\n");
        self::assertNotFalse($generated);
        self::assertNotFalse($own, 'one line each, the line break folded');
        self::assertGreaterThan($generated, $own);
        self::assertGreaterThan($own, strpos($body, '- **Tageslicht?**'));
    }

    public function test_a_gratis_twin_has_no_contact_documents_rooms_or_faq(): void
    {
        $venue = DetailVenues::withFaqEntries($this->em, DetailVenues::full($this->em));
        $venue->changePackage(Package::Free, null);
        $this->em->flush();

        $this->client->request('GET', self::MD);

        self::assertResponseIsSuccessful();
        $body = (string) $this->client->getResponse()->getContent();
        self::assertSame(
            ['## Ausstattung und Eignung', '## Hochzeit', '## Standort', '## Kontakt'],
            array_values(preg_grep('/^## /', explode("\n", $body)) ?: []),
            'Kontakt holds only the inquiry link',
        );
        self::assertStringNotContainsString('seeblick.example', $body);
        self::assertStringNotContainsString('instagram.com', $body);
        self::assertStringNotContainsString('.pdf', $body);
        self::assertStringNotContainsString('Preisliste', $body);
        self::assertStringNotContainsString('## Häufige Fragen', $body);
        self::assertStringNotContainsString('Tageslicht', $body);
        self::assertStringNotContainsString('Dürfen Hunde mit?', $body);
        self::assertStringNotContainsString('Rittersaal', $body);
        self::assertStringContainsString("\n- [Anfrage über das Formular](".self::HTML_URL."#anfrage)\n", $body, 'the inquiry form stays');
    }

    /** #77: prices, Hochzeitspakete, partners and the video follow the package; the three answers show on every one. */
    public function test_a_gratis_twin_has_the_answers_but_no_prices_packages_partners_or_video(): void
    {
        $venue = DetailVenues::withPricesAndLists($this->em, DetailVenues::full($this->em));
        $venue->changePackage(Package::Free, null);
        $this->em->flush();

        $body = $this->markdown();

        self::assertStringContainsString("\n## Drei Fragen an die Location\n\n- **Was ist hier einzigartig?** Der Blick über den See.\n- **Wo ist der schönste Fotospot?** Am Steg\n\n", $body);
        self::assertStringNotContainsString('Der Tipp für Paare', $body, 'an unanswered question is left out');
        foreach (['CHF', '## Preise', '## Hochzeitspakete', 'Ganztag', 'Abendpaket', '## Partner-Dienstleister', 'Foto Muster', 'DJ Beat', 'foto.example', '## Video', 'vimeo', 'Preisniveau'] as $needle) {
            self::assertStringNotContainsStringIgnoringCase($needle, $body, $needle);
        }
    }

    public function test_a_premium_twin_has_prices_every_package_every_partner_and_the_video_in_page_order(): void
    {
        $venue = DetailVenues::withPricesAndLists($this->em, DetailVenues::full($this->em));
        $venue->changePackage(Package::Premium, null);
        $this->em->flush();

        $body = $this->markdown();

        self::assertSame(
            ['## Drei Fragen an die Location', '## Video', '## Ausstattung und Eignung', '## Hochzeit', '## Preise', '## Hochzeitspakete', '## Räume', '## Partner-Dienstleister', '## Häufige Fragen', '## Standort', '## Kontakt', '## Dokumente'],
            array_values(preg_grep('/^## /', explode("\n", $body)) ?: []),
        );
        self::assertStringNotContainsString("\n\n\n", $body);
        self::assertStringContainsString("\n## Video\n\n- [Auf Vimeo ansehen](https://vimeo.com/76979871)\n", $body);
        self::assertStringContainsString('Preisniveau', $body, 'D1: a paid package keeps the Preisniveau the Gratis twin drops');
        self::assertStringContainsString("\n## Preise\n\n- **Saalmiete:** CHF 1'500 – 4'000\n- **Menü:** ab CHF 145 pro Person\n- **Mindestumsatz:** CHF 5'000\n", $body);
        self::assertStringContainsString("\n### Ganztag\n\n- CHF 185 pro Person\n- ab 40 Gästen\n\nApéro\nMenü\n\n### Abendpaket\n\n- CHF 12'500 ", $body);
        self::assertStringContainsString("\n## Partner-Dienstleister\n\n- Fotografie: [Foto Muster](https://foto.example)\n- DJs: DJ Beat\n", $body);
    }

    /** #79: the twin carries the page's new «Ausstattung» lines, in the page's places. */
    public function test_a_standard_twin_has_the_ausstattung_lines_of_the_page(): void
    {
        $venue = DetailVenues::withPricesAndLists($this->em, DetailVenues::full($this->em));
        $venue->changePackage(Package::Standard, null);
        DetailVenues::withAusstattung($this->em, $venue);

        $body = $this->markdown();

        self::assertStringContainsString("\n- **Tischformen:** Runde Tische, Lange Tafel\n- **Trauung:** Freie Trauung drinnen\n", $body);
        self::assertStringContainsString("; Sperrstunde 02:00 Uhr, verlängerbar; Musik im Saal bis 2 Uhr.\n- **Feier und Regeln:** Live-Band möglich (Starkstrom), Kerzen erlaubt, Konfetti / Reis werfen erlaubt\n- **Ausstattung:** ", $body);
        self::assertStringContainsString("\n- **Übernachtung:** Hotel in der Nähe: 2.5 km\n- **Paar und Service:** Raum zum Umziehen für das Paar, Hochzeitskoordinator vor Ort\n", $body);
        self::assertStringContainsString('Getränkepauschale möglich', $body);
        self::assertStringContainsString(
            "\n- **Mindestumsatz:** CHF 5'000\n- **Gebühr für eigenen Caterer:** CHF 800\n\n## Aktuelles Angebot\n\n- **Angebot:** Nov.–März −20 % auf die Saalmiete\n- **Gültig:** vom 01.11.2026 bis 31.03.2099\n\n## Hochzeitspakete\n",
            $body,
        );
        self::assertStringNotContainsString("\n\n\n", $body);
    }

    public function test_a_gratis_twin_has_no_standard_ausstattung_lines(): void
    {
        $venue = DetailVenues::full($this->em);
        $venue->changePackage(Package::Free, null);
        DetailVenues::withAusstattung($this->em, $venue);

        $body = $this->markdown();

        foreach (['Tischformen', 'Kerzen', 'Konfetti', 'Getränkepauschale', 'Gebühr für eigenen Caterer', 'Angebot', 'Nov.–März'] as $needle) {
            self::assertStringNotContainsString($needle, $body, $needle);
        }
        self::assertStringContainsString("\n- **Feier und Regeln:** Live-Band möglich (Starkstrom)\n", $body);
        self::assertStringContainsString("\n- **Übernachtung:** Hotel in der Nähe: 2.5 km\n", $body);
        self::assertStringContainsString('Sperrstunde 02:00 Uhr, verlängerbar', $body);
    }

    public function test_the_phone_number_and_the_email_address_never_appear(): void
    {
        DetailVenues::full($this->em);

        $this->client->request('GET', self::MD);

        $body = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString(DetailVenues::FULL_PHONE, $body);
        self::assertStringNotContainsString('44 123 45 67', $body);
        self::assertStringNotContainsString('info@seeblick.example', $body);
        self::assertStringNotContainsString('mailto:', $body);
        self::assertStringNotContainsString('/telefon', $body);
    }

    public function test_every_link_is_absolute_on_the_request_host(): void
    {
        DetailVenues::full($this->em);
        $this->client->setServerParameter('HTTPS', 'on');

        $this->client->request('GET', self::MD);

        preg_match_all('~\]\(([^)]*)\)~', (string) $this->client->getResponse()->getContent(), $links);
        $own = array_filter($links[1], static fn (string $link): bool => !str_contains($link, 'seeblick.example') && !str_contains($link, 'instagram.com'));
        self::assertCount(3, $own, 'the inquiry and the two documents');
        foreach ($own as $link) {
            self::assertStringStartsWith('https://localhost/', $link);
        }
    }

    public function test_venue_text_cannot_become_markdown_syntax(): void
    {
        $venue = DetailVenues::minimal('markdown-probe', '*Fett* [Link](https://evil.example)');
        $this->em->flush();
        $this->connection->executeStatement(
            'UPDATE venue_translations SET description = :text WHERE venue_id = :id',
            ['text' => "# Kein Titel\n- keine Liste\n<b>kein HTML</b>", 'id' => $venue->id()],
        );

        $this->client->request('GET', '/location/markdown-probe.md');

        $body = (string) $this->client->getResponse()->getContent();
        self::assertStringStartsWith("# \\*Fett\\* \\[Link\\](https://evil.example)\n", $body);
        self::assertStringContainsString("\n\\# Kein Titel\n\\- keine Liste\n\\<b\\>kein HTML\\</b\\>\n", $body);
    }

    public function test_a_liechtenstein_town_is_followed_by_liechtenstein_without_kanton(): void
    {
        VenueTranslationFactory::createOne(['venue' => \App\Factory\VenueFactory::createOne(['town' => DetailVenues::town('Vaduz')]), 'slug' => 'remise-vaduz']);

        $this->client->request('GET', '/location/remise-vaduz.md');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString("\n9490 Vaduz, Liechtenstein\n", (string) $this->client->getResponse()->getContent());
    }

    public function test_a_history_slug_redirects_to_the_current_markdown(): void
    {
        $venue = DetailVenues::full($this->em);
        VenueSlugHistoryFactory::createOne(['venue' => $venue, 'slug' => 'altes-schloss']);

        $this->client->request('GET', '/location/altes-schloss.md');

        self::assertResponseStatusCodeSame(301);
        self::assertSame(self::MD, $this->client->getResponse()->headers->get('Location'));
    }

    public function test_an_unpublished_venue_is_gone_and_an_unknown_one_missing(): void
    {
        VenueTranslationFactory::createOne([
            'venue' => \App\Factory\VenueFactory::createOne(['status' => VenueStatus::Unpublished, 'town' => DetailVenues::town('Bern')]),
            'slug' => 'entwurf',
        ]);

        $this->client->request('GET', '/location/entwurf.md');
        self::assertResponseStatusCodeSame(410);

        $this->client->request('GET', '/location/unbekannt.md');
        self::assertResponseStatusCodeSame(404);
    }

    public function test_the_detail_page_links_its_markdown(): void
    {
        DetailVenues::full($this->em);

        $crawler = $this->client->request('GET', '/location/'.DetailVenues::FULL_SLUG);

        self::assertResponseIsSuccessful();
        self::assertSame(self::HTML_URL.'.md', $crawler->filter('link[rel="alternate"][type="text/markdown"]')->attr('href'));
    }

    private function markdown(): string
    {
        $this->client->request('GET', self::MD);
        self::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }

    public function test_the_own_words_for_the_kind_and_the_further_languages_are_escaped(): void
    {
        DetailVenues::withContactExtras($this->em, DetailVenues::full($this->em));

        $this->client->request('GET', self::MD);

        self::assertResponseIsSuccessful();
        $body = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString("\n- Umgebaute \\*Seilbahnstation\\*\n", $body);
        self::assertStringContainsString("- **Art:** Umgebaute \\*Seilbahnstation\\*, Villa & Herrenhaus\n", $body);
        self::assertStringContainsString("- **Sprachen:** Deutsch, Englisch, Rätoromanisch, Gebärdensprache\n", $body);
        self::assertStringNotContainsString('Besondere Location', $body);
    }
}
