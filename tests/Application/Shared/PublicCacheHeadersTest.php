<?php

declare(strict_types=1);

namespace App\Tests\Application\Shared;

use App\Tests\Support\Contributions\QuestionnaireFields;
use App\Tests\Support\Http\PublicRouteFixtures;
use App\Tests\Support\Inquiries\InquiryFormFields;
use App\Tests\Support\Portal\PackageRequestFields;
use App\Tests\Support\Venues\DetailVenues;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\RouterInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The header table of S10 (#19, research D3): one row per route and answer, with the exact
 * `Cache-Control`. A new public route needs a row here and parameters in the walker.
 */
final class PublicCacheHeadersTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use PublicRouteFixtures;

    /** Two hours to the next Zurich midnight from FROZEN_NOW. */
    private const LISTING = 'public, s-maxage=7200, stale-if-error=86400, stale-while-revalidate=86400';
    private const PAGE = 'public, s-maxage=86400, stale-if-error=86400, stale-while-revalidate=86400';
    private const MISSING = 'public, s-maxage=3600';
    private const COUNT = 'max-age=60, public, s-maxage=86400, stale-while-revalidate=86400';
    private const PLACES = 'max-age=3600, public, s-maxage=86400';
    private const PRIVATE = 'no-store, private';
    private const NEVER_STORED = 'no-cache, private';

    private const DETAIL = '/location/'.DetailVenues::FULL_SLUG;
    private const OLD_DETAIL = '/hochzeitslocation/'.DetailVenues::FULL_SLUG;

    private KernelBrowser $client;
    private Connection $connection;

    protected function setUp(): void
    {
        self::mockTime(self::FROZEN_NOW);
        $this->client = self::createClient();
        $this->client->disableReboot();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    /**
     * The URLs may hold {number}, {gone}, {kind}, {guide}, {report}, {author}, {invitation}, {file} and {offer}. The route is null outside the public table.
     *
     * @return iterable<string, array{?string, string, string, int, string, ?string}> route, method, URL, status, Cache-Control, Vary
     */
    public static function headers(): iterable
    {
        yield 'listing' => ['listing', 'GET', '/locations', 200, self::LISTING, null];
        yield 'listing past the last page' => ['listing', 'GET', '/locations?page=2', 404, self::MISSING, null];
        yield 'old listing path' => ['legacy_listing', 'GET', '/hochzeitslocations', 301, self::PAGE, null];
        yield 'old listing path with a filter' => ['legacy_listing', 'GET', '/hochzeitslocations?canton=zh', 301, self::PAGE, null];
        yield 'old canton page' => ['legacy_listing_landing', 'GET', '/hochzeitslocations/zuerich', 301, self::PAGE, null];
        yield 'old kind page without a page' => ['legacy_listing_landing', 'GET', '/hochzeitslocations/besondere', 301, self::PAGE, null];
        yield 'old landing page, unknown' => ['legacy_listing_landing', 'GET', '/hochzeitslocations/unbekannt', 404, self::MISSING, null];
        yield 'old town page' => ['legacy_listing_town', 'GET', '/hochzeitslocations/zuerich/zuerich', 301, self::PAGE, null];
        yield 'old town page, unknown' => ['legacy_listing_town', 'GET', '/hochzeitslocations/zuerich/unbekannt', 404, self::MISSING, null];
        yield 'region page' => ['listing_landing', 'GET', '/zuerich', 200, self::LISTING, null];
        yield 'kind page' => ['listing_landing', 'GET', '/{kind}', 200, self::LISTING, null];
        yield 'landing page with a query' => ['listing_landing', 'GET', '/zuerich?guests=100', 200, self::LISTING, null];
        yield 'unknown landing page' => ['listing_landing', 'GET', '/unbekannt', 404, self::NEVER_STORED, null];
        yield 'combo page' => ['listing_landing_combo', 'GET', '/zuerich/hochzeitssaal', 200, self::LISTING, null];
        yield 'unknown combo page' => ['listing_landing_combo', 'GET', '/unbekannt/hochzeitssaal', 404, self::NEVER_STORED, null];
        yield 'detail' => ['venue_show', 'GET', self::DETAIL, 200, self::PAGE, null];
        yield 'detail, history slug' => ['venue_show', 'GET', '/location/'.self::HISTORY_SLUG, 301, self::PAGE, null];
        yield 'detail, unknown' => ['venue_show', 'GET', '/location/unbekannt', 404, self::MISSING, null];
        yield 'detail, unpublished' => ['venue_show', 'GET', '/location/{gone}', 410, self::MISSING, null];
        yield 'impressum' => ['impressum', 'GET', '/impressum', 200, self::PAGE, null];
        yield 'datenschutz' => ['datenschutz', 'GET', '/datenschutz', 200, self::PAGE, null];
        yield 'guides' => ['guides', 'GET', '/ratgeber', 200, self::LISTING, null];
        yield 'guide' => ['guide', 'GET', '/ratgeber/{guide}', 200, self::LISTING, null];
        yield 'guide, unknown' => ['guide', 'GET', '/ratgeber/unbekannt', 404, self::NEVER_STORED, null];
        yield 'guide author' => ['guide_author', 'GET', '/ratgeber/autor/{author}', 200, self::LISTING, null];
        yield 'expert reports' => ['expert_reports', 'GET', '/profi-empfehlungen', 200, self::LISTING, null];
        yield 'expert report' => ['expert_report', 'GET', '/profi-empfehlungen/{report}', 200, self::LISTING, null];
        yield 'expert report, unknown' => ['expert_report', 'GET', '/profi-empfehlungen/unbekannt', 404, self::NEVER_STORED, null];
        yield 'about' => ['about', 'GET', '/ueber-uns', 200, self::LISTING, null];
        yield 'offer' => ['portal_offer', 'GET', '/fuer-locations', 200, self::PAGE, null];
        yield 'offer request' => ['portal_offer_request', 'POST', '/fuer-locations/anfrage', 303, self::PRIVATE, null];
        yield 'backlink' => ['portal_backlink', 'GET', '/backlink', 200, self::PAGE, null];
        yield 'backlink submit, honeypot' => ['portal_backlink_submit', 'POST', '/backlink/einreichen', 303, self::PRIVATE, null];
        yield 'partner page' => ['portal_partners', 'GET', '/partner', 200, self::PAGE, null];
        yield 'curated list' => ['curated_list', 'GET', '/die-schoensten-hochzeitslocations', 200, self::PAGE, null];
        yield 'agb' => ['agb', 'GET', '/agb', 200, self::PAGE, null];
        yield 'near me' => ['nearby', 'GET', '/in-meiner-naehe', 200, self::PAGE, null];
        yield 'near me with a place' => ['nearby', 'GET', '/in-meiner-naehe?ort=8001', 200, self::PAGE, null];
        yield 'near me, premium only' => ['nearby', 'GET', '/in-meiner-naehe?package=premium', 200, self::PAGE, null];
        yield 'sitemap index' => ['sitemap', 'GET', '/sitemap.xml', 200, self::PAGE, null];
        yield 'pages sitemap' => ['sitemap_pages', 'GET', '/sitemap-pages.xml', 200, self::PAGE, null];
        yield 'venue sitemap' => ['sitemap_venues', 'GET', '/sitemap-venues-1.xml', 200, self::PAGE, null];
        yield 'venue sitemap past the last file' => ['sitemap_venues', 'GET', '/sitemap-venues-99.xml', 404, self::PAGE, null];
        yield 'robots' => ['robots', 'GET', '/robots.txt', 200, self::PAGE, null];
        yield 'llms.txt' => ['llms_txt', 'GET', '/llms.txt', 200, self::PAGE, null];
        yield 'venue markdown' => ['venue_markdown', 'GET', self::DETAIL.'.md', 200, self::PAGE, null];
        yield 'venue markdown, history slug' => ['venue_markdown', 'GET', '/location/'.self::HISTORY_SLUG.'.md', 301, self::PAGE, null];
        yield 'venue markdown, unknown' => ['venue_markdown', 'GET', '/location/unbekannt.md', 404, self::MISSING, null];
        yield 'venue markdown, unpublished' => ['venue_markdown', 'GET', '/location/{gone}.md', 410, self::MISSING, null];
        yield 'count' => ['_search_count', 'GET', '/_search/count', 200, self::COUNT, null];
        yield 'pins' => ['_search_pins', 'GET', '/_search/pins?region=zuerich', 200, self::COUNT, null];
        yield 'places' => ['_search_places', 'GET', '/_search/places?q=Zue', 200, self::PLACES, null];
        yield 'where suggestions' => ['_search_where', 'GET', '/_search/wo?q=Zue', 200, self::PLACES, null];
        yield 'home search' => ['home_search', 'GET', '/_search/suche?wo=Zue', 302, self::PLACES, null];
        yield 'phone' => ['venue_phone', 'GET', self::DETAIL.'/telefon', 200, self::PRIVATE, 'Accept'];
        yield 'phone, history slug' => ['venue_phone', 'GET', '/location/'.self::HISTORY_SLUG.'/telefon', 301, self::PRIVATE, 'Accept'];
        yield 'merkliste' => ['merkliste', 'GET', '/merkliste', 200, self::PRIVATE, null];
        yield 'merkliste toggle' => ['merkliste_toggle', 'POST', '/merkliste/{number}', 303, self::PRIVATE, null];
        yield 'merkliste sync' => ['merkliste_sync', 'POST', '/merkliste', 204, self::PRIVATE, null];
        yield 'inquiry' => ['inquiry_submit', 'POST', self::DETAIL.'/anfrage', 303, self::PRIVATE, null];
        yield 'invitation' => ['invitation', 'GET', '/einladung/{invitation}', 200, self::PRIVATE, null];
        yield 'invitation, step' => ['invitation_step', 'GET', '/einladung/{invitation}/schritt/1', 200, self::PRIVATE, null];
        yield 'invitation, saving a step' => ['invitation_step', 'POST', '/einladung/{invitation}/schritt/1', 303, self::PRIVATE, null];
        yield 'invitation, file' => ['invitation_file', 'GET', '/einladung/{invitation}/dateien/{file}/original', 200, self::PRIVATE, null];
        yield 'invitation, unknown file' => ['invitation_file', 'GET', '/einladung/{invitation}/dateien/x/original', 404, self::PRIVATE, null];
        yield 'invitation, video' => ['invitation_video', 'POST', '/einladung/{invitation}/videos', 200, self::PRIVATE, null];
        yield 'invitation, video without a piece' => ['invitation_video_piece', 'POST', '/einladung/{invitation}/videos/x', 422, self::PRIVATE, null];
        yield 'invitation, thanks before sending' => ['invitation_thanks', 'GET', '/einladung/{invitation}/danke', 302, self::PRIVATE, null];
        yield 'invitation, any other address' => ['invitation_fallback', 'GET', '/einladung/{invitation}/anderes', 303, self::PRIVATE, null];
        yield 'invitation, any other address, unknown' => ['invitation_fallback', 'GET', '/einladung/unbekannt/anderes', 404, self::PRIVATE, null];
        yield 'invitation, unknown' => ['invitation', 'GET', '/einladung/unbekannt', 404, self::PRIVATE, null];
        yield 'personal offer' => ['crm_offer', 'GET', '/angebot/{offer}', 200, self::PRIVATE, null];
        yield 'personal offer, confirming' => ['crm_offer', 'POST', '/angebot/{offer}', 303, self::PRIVATE, null];
        yield 'personal offer, unknown' => ['crm_offer', 'GET', '/angebot/unbekannt', 404, self::PRIVATE, null];
        yield 'personal offer, any other address' => ['crm_offer_fallback', 'GET', '/angebot/{offer}/anderes', 303, self::PRIVATE, null];
        yield 'personal offer, any other address, unknown' => ['crm_offer_fallback', 'GET', '/angebot/unbekannt/anderes', 404, self::PRIVATE, null];
        yield 'home' => ['home', 'GET', '/', 200, self::LISTING, null];
        yield 'home, HEAD' => ['home', 'HEAD', '/', 200, self::LISTING, null];
        yield 'back from the billing system' => ['billing_connection_return', 'GET', '/bexio/verbunden?code=x&state=y', 200, self::PRIVATE, null];
        yield 'health' => ['health', 'GET', '/health', 200, self::PRIVATE, null];
        yield 'stats' => ['_stats_collect', 'POST', '/_stats', 204, self::PRIVATE, null];
        // #64: the paths before the move. The redirects are public like the slug 301, the old telefon path too.
        yield 'old detail path' => ['legacy_venue_show', 'GET', self::OLD_DETAIL, 301, self::PAGE, null];
        yield 'old detail path, history slug' => ['legacy_venue_show', 'GET', '/hochzeitslocation/'.self::HISTORY_SLUG, 301, self::PAGE, null];
        yield 'old detail path, unknown' => ['legacy_venue_show', 'GET', '/hochzeitslocation/unbekannt', 404, self::MISSING, null];
        yield 'old detail path, unpublished' => ['legacy_venue_show', 'GET', '/hochzeitslocation/{gone}', 410, self::MISSING, null];
        yield 'old markdown path' => ['legacy_venue_markdown', 'GET', self::OLD_DETAIL.'.md', 301, self::PAGE, null];
        yield 'old markdown path, history slug' => ['legacy_venue_markdown', 'GET', '/hochzeitslocation/'.self::HISTORY_SLUG.'.md', 301, self::PAGE, null];
        yield 'old markdown path, unknown' => ['legacy_venue_markdown', 'GET', '/hochzeitslocation/unbekannt.md', 404, self::MISSING, null];
        yield 'old markdown path, unpublished' => ['legacy_venue_markdown', 'GET', '/hochzeitslocation/{gone}.md', 410, self::MISSING, null];
        yield 'old phone path' => ['legacy_venue_phone', 'GET', self::OLD_DETAIL.'/telefon', 301, self::PAGE, null];
        yield 'old phone path, history slug' => ['legacy_venue_phone', 'GET', '/hochzeitslocation/'.self::HISTORY_SLUG.'/telefon', 301, self::PAGE, null];
        yield 'old phone path, unknown' => ['legacy_venue_phone', 'GET', '/hochzeitslocation/unbekannt/telefon', 404, self::MISSING, null];
        yield 'old phone path, unpublished' => ['legacy_venue_phone', 'GET', '/hochzeitslocation/{gone}/telefon', 410, self::MISSING, null];
        yield 'old inquiry path' => ['legacy_inquiry_submit', 'POST', self::OLD_DETAIL.'/anfrage', 308, self::PRIVATE, null];
        yield 'batch inquiry' => ['inquiry_batch', 'GET', '/anfrage?nr[]={number}', 200, self::PAGE, null];
        yield 'batch inquiry, nothing chosen' => ['inquiry_batch', 'GET', '/anfrage', 200, self::PAGE, null];
        yield 'batch inquiry sent' => ['inquiry_batch_submit', 'POST', '/anfrage', 303, self::PRIVATE, null];
        yield 'batch confirmation' => ['inquiry_batch_sent', 'GET', '{signed}/anfrage/gesendet?nr[]={number}', 200, self::PAGE, null];
        yield 'batch confirmation, unsigned' => ['inquiry_batch_sent', 'GET', '/anfrage/gesendet?nr[]={number}', 404, self::MISSING, null];
        yield 'old near me path' => ['legacy_nearby', 'GET', '/hochzeitslocation-in-meiner-naehe', 301, self::PAGE, null];
        yield 'old near me path with a place' => ['legacy_nearby', 'GET', '/hochzeitslocation-in-meiner-naehe?ort=8001', 301, self::PAGE, null];
        yield 'no route' => [null, 'GET', '/gibt-es-nicht', 404, self::NEVER_STORED, null];
        yield 'back office' => [null, 'GET', '/admin/login', 200, self::PRIVATE, null];
    }

    #[DataProvider('headers')]
    public function test_a_route_sends_its_cache_headers(?string $route, string $method, string $url, int $status, string $cacheControl, ?string $vary): void
    {
        $data = $this->seedPublicRoutes();
        $posted = self::posted($route, ['_token' => 'csrf-token'] + InquiryFormFields::valid(['started' => $data['started']]), $data['number']);
        $url = strtr($url, ['{number}' => (string) $data['number'], '{gone}' => $data['gone'], '{kind}' => $data['kind'], '{guide}' => $data['guide'], '{report}' => $data['report'], '{author}' => $data['author'], '{invitation}' => $data['invitation'], '{file}' => $data['file'], '{offer}' => $data['offer']]);
        if (str_starts_with($url, '{signed}')) {
            $signer = self::getContainer()->get(UriSigner::class);
            self::assertInstanceOf(UriSigner::class, $signer);
            $url = $signer->sign('http://localhost'.substr($url, \strlen('{signed}')));
        }

        $this->client->request(
            $method,
            $url,
            'POST' === $method ? $posted : [],
            [],
            ['HTTP_SEC_FETCH_SITE' => 'same-origin'],
        );
        $response = $this->client->getResponse();

        self::assertSame($status, $response->getStatusCode());
        self::assertSame($cacheControl, $response->headers->get('Cache-Control'));
        self::assertSame($vary, $response->headers->get('Vary'));
    }

    /**
     * Every POST route takes the inquiry's body, which the routes without a form ignore; the package request has its own form.
     * The partner form posts only its filled honeypot, a 303 with nothing stored: the multipart upload is BacklinkTest's.
     * The batch inquiry (#74) adds the venue to the inquiry's body.
     *
     * @param array<string, mixed> $inquiryBody
     *
     * @return array<string, mixed>
     */
    private static function posted(?string $route, array $inquiryBody, int $number): array
    {
        return match ($route) {
            'inquiry_batch_submit' => $inquiryBody + ['nr' => [(string) $number]],
            'crm_offer' => ['offer_confirmation' => ['_token' => 'csrf-token']],
            'invitation_step' => QuestionnaireFields::step(1),
            'invitation_video' => ['name' => 'Fest.mp4', 'size' => '1000'],
            'portal_offer_request' => ['_token' => 'csrf-token'] + PackageRequestFields::valid(),
            'portal_backlink_submit' => ['partner_submission' => ['website' => 'https://spam.example', '_token' => 'csrf-token']],
            default => $inquiryBody,
        };
    }

    public function test_the_phone_limit_answers_private(): void
    {
        $this->seedPublicRoutes();
        for ($i = 0; $i < 20; ++$i) {
            $this->client->request('GET', self::DETAIL.'/telefon');
            self::assertResponseIsSuccessful();
        }

        $this->client->request('GET', self::DETAIL.'/telefon');

        self::assertResponseStatusCodeSame(429);
        self::assertSame(self::PRIVATE, $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame('Accept', $this->client->getResponse()->headers->get('Vary'));
    }

    public function test_the_table_has_a_row_for_every_public_route(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        $routes = [];
        foreach ($router->getRouteCollection()->all() as $name => $route) {
            $hasFirewall = 1 === preg_match('#^/(admin|konto)(/|$)#', $route->getPath());
            $routes[] = $hasFirewall ? null : $route->getDefault('_canonical_route') ?? $name;
        }
        $routes = array_diff(array_filter($routes), PublicPagesStartNoSessionTest::DEV_ONLY);
        $rows = array_filter(array_column(iterator_to_array(self::headers()), 0));

        self::assertEqualsCanonicalizing(array_values(array_unique($routes)), array_values(array_unique($rows)));
    }
}
