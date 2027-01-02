<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Admin\ValueObject\AdminRole;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Cms\ResetsContentBlocks;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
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
    use ClockSensitiveTrait;
    use Factories;
    use ResetsContentBlocks;

    private const string PAGE = '/fuer-locations';

    protected function setUp(): void
    {
        $this->startAdminSession();
        $this->resetContentBlocks();
        self::mockTime('2027-03-01 10:00:00 UTC');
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

    public function test_each_card_names_its_pin_and_the_form_its_two_prices(): void
    {
        $crawler = $this->client->request('GET', self::PAGE);

        self::assertSame(['Grauer Pin', 'Normaler Pin', 'Farbiger Pin'], $this->texts($crawler, '.offer-card .offer-card__pin'));
        self::assertSame(
            ['standard CHF 250 pro Jahr', 'premium CHF 650 pro Jahr'],
            $crawler->filter('#anfrage .offer-request__choice')->each(
                static fn (Crawler $choice): string => $choice->filter('input[type="radio"]')->attr('value').' '.$choice->filter('.offer-request__choice-price')->text(),
            ),
        );
        self::assertSame('standard', $crawler->filter('#anfrage input[type="radio"][checked]')->attr('value'));
    }

    public function test_the_founding_offer_halves_the_first_year_until_its_last_day(): void
    {
        self::mockTime('2027-06-30 21:00:00 UTC');
        $crawler = $this->client->request('GET', self::PAGE);

        $founding = ['Im ersten Jahr CHF 125 bei Einreichung bis 30. Juni 2027', 'Im ersten Jahr CHF 325 bei Einreichung bis 30. Juni 2027'];
        self::assertSame($founding, $this->texts($crawler, '.offer-card .offer-card__founding'));
        self::assertSame($founding, $this->texts($crawler, '.offer-hero__package .offer-hero__founding'));
        // An hour before the end in Zurich: the copy in the cache ends with the offer.
        self::assertSame('3600', $this->client->getResponse()->headers->getCacheControlDirective('s-maxage'));

        self::mockTime('2027-06-30 22:00:00 UTC');
        $crawler = $this->client->request('GET', self::PAGE);

        self::assertSame(['CHF 0, für immer', 'CHF 250 pro Jahr', 'CHF 650 pro Jahr'], $this->texts($crawler, '.offer-card .offer-card__price'));
        self::assertCount(3, $crawler->filter('#angebote .offer-list li'));
        self::assertCount(5, $crawler->filter('#fragen .offer-faq h3'));
        self::assertStringNotContainsString('Juni 2027', $crawler->filter('main')->text());
        self::assertStringNotContainsString('CHF 325', $crawler->filter('main')->text());
    }

    public function test_a_newsletters_source_goes_on_to_every_sign_up_link(): void
    {
        $crawler = $this->client->request('GET', self::PAGE.'?quelle=news-januar');

        self::assertSame(
            [
                '/konto/registrieren?quelle=news-januar',
                '/konto/registrieren?quelle=news-januar',
                '/konto/registrieren?paket=standard&quelle=news-januar',
                '/konto/registrieren?paket=premium&quelle=news-januar',
            ],
            $crawler->filter('main a[href^="/konto/registrieren"]')->each(static fn (Crawler $a): string => (string) $a->attr('href')),
        );
        self::assertFalse($this->client->getResponse()->headers->has('Set-Cookie'));
    }

    #[TestWith(['quelle=%3Cscript%3E'])]
    #[TestWith(['quelle[]=news'])]
    #[TestWith(['quelle=Januar'])]
    public function test_a_source_that_is_not_ours_changes_nothing(string $query): void
    {
        $crawler = $this->client->request('GET', self::PAGE.'?'.$query);

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('main a[href*="quelle"]'));
        self::assertSame('/konto/registrieren?paket=premium', $crawler->filter('.offer-card--premium a.btn')->attr('href'));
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

    public function test_the_buttons_lead_to_the_registration_and_the_claim_search(): void
    {
        $crawler = $this->client->request('GET', self::PAGE);

        self::assertSame(
            ['Gratis eintragen /konto/registrieren', 'Mit Standard starten /konto/registrieren?paket=standard', 'Mit Premium starten /konto/registrieren?paket=premium'],
            $crawler->filter('.offer-card__action a.btn')->each(static fn (Crawler $a): string => $a->text().' '.$a->attr('href')),
        );
        self::assertSame('Paket anfragen', $crawler->filter('main section#anfrage h2')->text());

        $claim = $crawler->filter('.offer__claim a');
        self::assertSame('Eintrag übernehmen', $claim->text());
        self::assertSame($this->claimSearchPath(), $claim->attr('href'));
    }

    public function test_offers_terms_and_six_questions_are_on_the_page(): void
    {
        $crawler = $this->client->request('GET', self::PAGE);

        self::assertSame(
            ['Die drei Pakete', 'Angebote und Extras', 'Vertrag und Kündigung', 'Häufige Fragen', 'Paket anfragen'],
            $this->texts($crawler, 'main h2'),
        );
        self::assertSame(
            ['Blogbeitrag einzeln CHF 250', 'Gründungsangebot: −50 % im ersten Jahr bei Einreichung bis 30. Juni 2027', '30 Tage gratis testen', '2 Jahre im Voraus: −10 %'],
            $this->texts($crawler, '#angebote .offer-list li'),
        );
        self::assertSame(
            ['Vertrag über 12 Monate', 'Automatische Verlängerung', 'Kündigung bis 30 Tage vor Ablauf'],
            $this->texts($crawler, '#vertrag .offer-list li'),
        );
        self::assertSame(
            [
                'Was kostet der Gratis-Eintrag?',
                'Was ist das Gründungsangebot?',
                'Wie lange läuft der Vertrag, und wie kündige ich?',
                'Kann ich ein Paket zuerst testen?',
                'Wie bezahle ich?',
                'Meine Location ist schon eingetragen. Was nun?',
            ],
            $this->texts($crawler, '#fragen .offer-faq h3'),
        );
        self::assertCount(6, $crawler->filter('#fragen .offer-faq p'));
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

        $crawler = $this->client->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();
        self::assertSame(['Nur zwei Fotos', 'Kein Video'], $this->texts($crawler, '.offer-card--standard .offer-staff li'));
        self::assertSame('zwei', $crawler->filter('.offer-card--standard .offer-staff strong')->text());
        self::assertCount(0, $crawler->filter('.offer-card--standard .offer-list'));

        self::assertCount(6, $crawler->filter('.offer-card--free .offer-list li'));
        self::assertCount(12, $crawler->filter('.offer-card--premium .offer-list li'));
        self::assertCount(4, $crawler->filter('#angebote .offer-list li'));
        self::assertCount(3, $crawler->filter('#vertrag .offer-list li'));
        self::assertCount(6, $crawler->filter('#fragen .offer-faq h3'));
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
