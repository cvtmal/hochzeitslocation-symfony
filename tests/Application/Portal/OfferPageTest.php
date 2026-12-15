<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Admin\ValueObject\AdminRole;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Cms\ResetsContentBlocks;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * `/fuer-locations` (#67): cached like every public page, three packages with their default prices and
 * contents, the buttons' targets, and a text block that replaces its own default and nothing else.
 */
final class OfferPageTest extends WebTestCase
{
    use AdminSession {
        setUp as private startAdminSession;
        tearDown as private endAdminSession;
    }
    use Factories;
    use ResetsContentBlocks;

    private const string PAGE = '/fuer-locations';

    protected function setUp(): void
    {
        $this->startAdminSession();
        $this->resetContentBlocks();
    }

    protected function tearDown(): void
    {
        $this->resetContentBlocks();
        $this->endAdminSession();
    }

    public function test_the_page_is_cached_and_sets_no_cookie(): void
    {
        $this->client->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();
        $response = $this->client->getResponse();
        self::assertSame('public, s-maxage=86400, stale-if-error=86400, stale-while-revalidate=86400', $response->headers->get('Cache-Control'));
        self::assertFalse($response->headers->has('Set-Cookie'));
        self::assertSame([], $this->client->getCookieJar()->all());
    }

    public function test_it_shows_three_packages_with_their_default_prices(): void
    {
        $crawler = $this->client->request('GET', self::PAGE);

        self::assertSame(['Gratis', 'Standard', 'Premium'], $this->texts($crawler, '.offer-card .offer-card__name'));
        self::assertSame(['CHF 0, für immer', 'CHF 250 pro Jahr', 'CHF 650 pro Jahr'], $this->texts($crawler, '.offer-card .offer-card__price'));
        self::assertSame([6, 12, 12], $crawler->filter('.offer-card')->each(static fn (Crawler $card): int => $card->filter('.offer-list li')->count()));
        self::assertSame('1 Foto', $crawler->filter('.offer-card--free .offer-list li')->first()->text());
        self::assertSame('Alles aus Standard', $crawler->filter('.offer-card--premium .offer-list li')->first()->text());
    }

    public function test_the_hero_names_the_three_prices_and_leads_to_the_registration_and_the_packages(): void
    {
        $crawler = $this->client->request('GET', self::PAGE);

        self::assertSame(['Gratis', 'Standard', 'Premium'], $this->texts($crawler, '.offer-hero__package .offer-hero__name'));
        self::assertSame(
            ['CHF 0, für immer', 'CHF 250 pro Jahr, zzgl. MWST', 'CHF 650 pro Jahr, zzgl. MWST'],
            $this->texts($crawler, '.offer-hero__package .offer-hero__price'),
        );
        self::assertSame(
            ['Gratis eintragen /konto/registrieren', 'Pakete und Preise ansehen #pakete'],
            $crawler->filter('.offer-hero__actions a.btn')->each(static fn (Crawler $a): string => $a->text().' '.$a->attr('href')),
        );
        self::assertCount(1, $crawler->filter('main section#pakete'));
    }

    public function test_each_card_names_its_pin_and_a_paid_button_names_its_package_for_the_form(): void
    {
        $crawler = $this->client->request('GET', self::PAGE);

        self::assertSame(['Grauer Pin', 'Normaler Pin', 'Farbiger Pin'], $this->texts($crawler, '.offer-card .offer-card__pin'));
        // `js/offer-package.js` ticks the radio with this value; Gratis has no radio to tick. The form opens on Standard.
        self::assertSame(
            ['standard', 'premium'],
            $crawler->filter('.offer-card__action a[data-offer-package]')->each(static fn (Crawler $a): string => (string) $a->attr('data-offer-package')),
        );
        self::assertSame(
            ['standard CHF 250 pro Jahr', 'premium CHF 650 pro Jahr'],
            $crawler->filter('#anfrage .offer-request__choice')->each(
                static fn (Crawler $choice): string => $choice->filter('input[type="radio"]')->attr('value').' '.$choice->filter('.offer-request__choice-price')->text(),
            ),
        );
        self::assertSame('standard', $crawler->filter('#anfrage input[type="radio"][checked]')->attr('value'));
    }

    public function test_only_the_two_paid_packages_say_that_vat_comes_on_top(): void
    {
        $crawler = $this->client->request('GET', self::PAGE);

        // Twice in the hero's price list, twice on the cards; no form partial, label or confirmation adds one.
        self::assertSame(4, substr_count((string) $this->client->getResponse()->getContent(), 'zzgl. MWST'));
        self::assertCount(2, $crawler->filter('.offer-card .offer-card__vat'));
        self::assertCount(0, $crawler->filter('.offer-card--free .offer-card__vat'));
        self::assertSame('zzgl. MWST', $crawler->filter('.offer-card--standard .offer-card__vat')->text());
        self::assertSame('zzgl. MWST', $crawler->filter('.offer-card--premium .offer-card__vat')->text());
    }

    public function test_the_buttons_lead_to_the_registration_the_claim_search_and_the_request_section(): void
    {
        $crawler = $this->client->request('GET', self::PAGE);

        self::assertSame(
            ['Gratis eintragen /konto/registrieren', 'Standard anfragen #anfrage', 'Premium anfragen #anfrage'],
            $crawler->filter('.offer-card__action a.btn')->each(static fn (Crawler $a): string => $a->text().' '.$a->attr('href')),
        );
        self::assertCount(2, $crawler->filter('main a[href="#anfrage"]'));
        self::assertSame('Paket anfragen', $crawler->filter('main section#anfrage h2')->text());

        $claim = $crawler->filter('.offer__claim a');
        self::assertSame('Eintrag übernehmen', $claim->text());
        self::assertSame($this->claimSearchPath(), $claim->attr('href'));
    }

    public function test_offers_terms_and_five_questions_are_on_the_page(): void
    {
        $crawler = $this->client->request('GET', self::PAGE);

        self::assertSame(
            ['Die drei Pakete', 'Angebote und Extras', 'Vertrag und Kündigung', 'Häufige Fragen', 'Paket anfragen'],
            $this->texts($crawler, 'main h2'),
        );
        self::assertSame(
            ['Blogbeitrag einzeln CHF 250', 'Gründungsangebot: −50 % im ersten Jahr bei Abschluss in den ersten 6 Monaten', '30 Tage gratis testen', '2 Jahre im Voraus: −10 %'],
            $this->texts($crawler, '#angebote .offer-list li'),
        );
        self::assertSame(
            ['Vertrag über 12 Monate', 'Automatische Verlängerung', 'Kündigung 1 Monat vor Ablauf'],
            $this->texts($crawler, '#vertrag .offer-list li'),
        );
        self::assertSame(
            [
                'Was kostet der Gratis-Eintrag?',
                'Wie lange läuft der Vertrag, und wie kündige ich?',
                'Kann ich ein Paket zuerst testen?',
                'Wie bezahle ich?',
                'Meine Location ist schon eingetragen. Was nun?',
            ],
            $this->texts($crawler, '#fragen .offer-faq h3'),
        );
        self::assertCount(5, $crawler->filter('#fragen .offer-faq p'));
        self::assertStringStartsWith('mailto:', (string) $crawler->filter('#fragen .offer-questions__contact a')->attr('href'));
    }

    public function test_title_description_and_canonical_are_the_pages_own(): void
    {
        $crawler = $this->client->request('GET', self::PAGE);

        self::assertSame('Für Locations: Pakete und Preise | Hochzeitslocation', $crawler->filter('title')->text());
        self::assertStringStartsWith('Trag deine Hochzeitslocation gratis ein', (string) $crawler->filter('meta[name="description"]')->attr('content'));
        self::assertSame('http://localhost'.self::PAGE, $crawler->filter('link[rel="canonical"]')->attr('href'));
        self::assertCount(0, $crawler->filter('meta[name="robots"]'));
        self::assertSame(['Pakete und Preise für Locations'], $this->texts($crawler, 'h1'));
        self::assertCount(1, $crawler->filter('.offer__intro p'));
    }

    public function test_a_saved_block_replaces_its_default_and_the_others_stay(): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->save('fuer_locations.contents_standard', "- Nur **zwei** Fotos\r\n- Kein Video");
        $this->save('fuer_locations.price_standard', 'CHF 300 pro Jahr');

        $crawler = $this->client->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();
        self::assertSame(['Nur zwei Fotos', 'Kein Video'], $this->texts($crawler, '.offer-card--standard .offer-staff li'));
        self::assertSame('zwei', $crawler->filter('.offer-card--standard .offer-staff strong')->text());
        self::assertCount(0, $crawler->filter('.offer-card--standard .offer-list'));
        self::assertSame(['CHF 0, für immer', 'CHF 300 pro Jahr', 'CHF 650 pro Jahr'], $this->texts($crawler, '.offer-card .offer-card__price'));
        // P2: the note is the page's, so an edited price keeps it.
        self::assertSame('zzgl. MWST', $crawler->filter('.offer-card--standard .offer-card__vat')->text());
        // The hero and the form's tile read the same block as the card.
        self::assertSame('CHF 300 pro Jahr, zzgl. MWST', $crawler->filter('.offer-hero__package--standard .offer-hero__price')->text());
        self::assertSame('CHF 300 pro Jahr', $crawler->filter('#anfrage .offer-request__choice-price')->first()->text());

        self::assertCount(6, $crawler->filter('.offer-card--free .offer-list li'));
        self::assertCount(12, $crawler->filter('.offer-card--premium .offer-list li'));
        self::assertCount(4, $crawler->filter('#angebote .offer-list li'));
        self::assertCount(3, $crawler->filter('#vertrag .offer-list li'));
        self::assertCount(5, $crawler->filter('#fragen .offer-faq h3'));
        self::assertCount(0, $crawler->filter('.offer__intro.offer-staff'));
    }

    public function test_an_anonymous_visitor_of_the_claim_link_is_sent_to_the_login(): void
    {
        $href = $this->client->request('GET', self::PAGE)->filter('.offer__claim a')->attr('href');
        self::assertNotNull($href);

        $this->client->request('GET', $href);

        $response = $this->client->getResponse();
        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        self::assertSame('/konto/anmelden', str_replace('http://localhost', '', (string) $response->headers->get('Location')));
    }

    /**
     * Through the back-office form, as staff do: the save refreshes the snapshot the page reads.
     */
    private function save(string $key, string $body): void
    {
        $crawler = $this->client->request('GET', '/admin/textbausteine/'.$key);
        self::assertResponseIsSuccessful();

        $this->client->submit($crawler->filter('form#text-block-form')->form(), ['text_block[locales][de][body]' => $body]);
        self::assertResponseStatusCodeSame(303);
    }

    /**
     * @return list<string>
     */
    private function texts(Crawler $crawler, string $selector): array
    {
        return $crawler->filter($selector)->each(static fn (Crawler $node): string => $node->text());
    }

    private function claimSearchPath(): string
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        return $router->generate('portal_claims_search');
    }
}
