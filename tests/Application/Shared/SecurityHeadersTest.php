<?php

declare(strict_types=1);

namespace App\Tests\Application\Shared;

use App\Cms\Controller\VenueEditController;
use App\Factory\InvitationFactory;
use App\Factory\VenueFactory;
use App\Factory\VenueSlugHistoryFactory;
use App\Factory\VenueTranslationFactory;
use App\Portal\Controller\LocationEditController;
use App\Shared\Security\ContentSecurityPolicy;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\RouterInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * SEC-1 on every kind of response. Debug is off so that the bytes are the production header:
 * with debug on the toolbar rewrites the policy and Symfony lifts it from its exception page.
 */
final class SecurityHeadersTest extends WebTestCase
{
    // Only its staff helpers: this class's own setUp() and tearDown() win over the trait's.
    use AdminSession;
    use Factories;
    use ImportsTownDataset;

    private const string POLICY = "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-src https://www.google.com https://www.youtube-nocookie.com https://player.vimeo.com; frame-ancestors 'none'";
    /** #52's route-scoped policy, a literal copy so a change to the constant shows up here. */
    private const string MAPS_POLICY = "default-src 'none'; script-src 'self' 'unsafe-eval' blob: https://*.googleapis.com https://*.gstatic.com https://*.google.com https://*.ggpht.com https://*.googleusercontent.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; img-src 'self' data: https://*.googleapis.com https://*.gstatic.com https://*.google.com https://*.googleusercontent.com; font-src 'self' https://fonts.gstatic.com; connect-src 'self' data: blob: https://*.googleapis.com https://*.google.com https://*.gstatic.com; worker-src blob:; form-action 'self'; base-uri 'none'; frame-src https://www.google.com; frame-ancestors 'none'";

    /** #85: the site policy with the swisstopo tile host in `img-src`, a literal copy. */
    private const string PIN_MAP_IMG_SRC = "img-src 'self' https://wmts.geo.admin.ch;";

    private KernelBrowser $client;
    private Connection $connection;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient(['debug' => false]);
        $this->client->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
        $pool = self::getContainer()->get('cache.phone_reveal');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        parent::tearDown();
    }

    public function test_every_kind_of_response_carries_the_headers(): void
    {
        $venue = DetailVenues::full($this->em);
        VenueSlugHistoryFactory::createOne(['venue' => $venue, 'slug' => 'alter-name']);
        VenueTranslationFactory::createOne([
            'venue' => VenueFactory::createOne(['status' => VenueStatus::Unpublished, 'town' => DetailVenues::town('Bern')]),
            'slug' => 'abgemeldet',
        ]);
        $detail = '/location/'.DetailVenues::FULL_SLUG;

        // [url, status, a text/html response, Accept]
        $rows = [
            ['/locations', 200, true, null],
            ['/zuerich', 200, true, null],
            ['/zuerich/hochzeitssaal', 200, true, null],
            ['/gibt-es-nicht', 404, true, null],
            ['/hochzeitslocations', 301, true, null],
            [$detail, 200, true, null],
            [$detail.'/telefon', 200, true, null],
            [$detail.'/telefon', 200, false, 'application/json'],
            ['/_search/count', 200, false, null],
            ['/_search/pins?region=zuerich', 200, false, null],
            ['/_search/places?q=zu', 200, false, null],
            ['/_search/wo?q=zu', 200, false, null],
            ['/_search/suche?wo=zu', 302, true, null],
            ['/health', 200, false, null],
            ['/', 200, true, null],
            ['/location/alter-name', 301, true, null],
            ['/robots.txt', 200, false, null],
            ['/sitemap.xml', 200, false, null],
            ['/location/gibt-es-nicht', 404, true, null],
            ['/location/abgemeldet', 410, true, null],
            ['/anfrage', 200, true, null],
            ['/admin/login', 200, true, null],
        ];

        foreach ($rows as [$url, $status, $html, $accept]) {
            $this->client->request('GET', $url, server: null === $accept ? [] : ['HTTP_ACCEPT' => $accept]);

            $response = $this->client->getResponse();
            self::assertSame($status, $response->getStatusCode(), $url);
            $this->assertPlainHeaders($response, $url);
            self::assertSame($html ? self::POLICY : null, $response->headers->get('Content-Security-Policy'), $url);
        }
    }

    public function test_a_forced_500_carries_the_headers(): void
    {
        $dispatcher = $this->client->getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(KernelEvents::CONTROLLER, static function (ControllerEvent $event): void {
            if ($event->isMainRequest()) {
                throw new \RuntimeException('forced');
            }
        });

        $this->client->request('GET', '/locations');

        $response = $this->client->getResponse();
        self::assertSame(500, $response->getStatusCode());
        $this->assertPlainHeaders($response, '500');
        self::assertSame(self::POLICY, $response->headers->get('Content-Security-Policy'));
    }

    public function test_public_pages_never_carry_a_nonce(): void
    {
        DetailVenues::full($this->em);

        foreach (['/locations', '/location/'.DetailVenues::FULL_SLUG] as $url) {
            $this->client->request('GET', $url);

            self::assertSame(self::POLICY, $this->client->getResponse()->headers->get('Content-Security-Policy'), $url);
            self::assertStringNotContainsString('nonce=', (string) $this->client->getResponse()->getContent(), $url);
        }
    }

    public function test_the_near_me_page_carries_the_maps_policy(): void
    {
        $this->client->request('GET', '/in-meiner-naehe?ort=8712');
        $response = $this->client->getResponse();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(self::MAPS_POLICY, $response->headers->get('Content-Security-Policy'));
        self::assertSame('camera=(), microphone=(), geolocation=(self), payment=()', $response->headers->get('Permissions-Policy'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        self::assertStringNotContainsString('nonce=', (string) $response->getContent());
    }

    public function test_a_venue_with_a_google_place_carries_the_places_policy(): void
    {
        // #53: the policy is set per response by venue_google_rating(), not by a route default.
        $saved = [$_SERVER['GOOGLE_MAPS_JS_KEY'] ?? null, $_ENV['GOOGLE_MAPS_JS_KEY'] ?? null];
        $_SERVER['GOOGLE_MAPS_JS_KEY'] = $_ENV['GOOGLE_MAPS_JS_KEY'] = 'test-key';
        try {
            $venue = DetailVenues::full($this->em);
            $this->em->flush();
            $this->connection->executeStatement("UPDATE venues SET google_place_id = 'ChIJN1t_tDeuEmsRUsoyG83frY4' WHERE id = ?", [$venue->id()]);

            $this->client->request('GET', '/location/'.DetailVenues::FULL_SLUG);
            $response = $this->client->getResponse();

            self::assertSame(200, $response->getStatusCode());
            self::assertSame(ContentSecurityPolicy::GOOGLE_PLACES_POLICY, $response->headers->get('Content-Security-Policy'));
            $this->assertPlainHeaders($response, 'detail with a Google place');
            self::assertStringNotContainsString('nonce=', (string) $response->getContent());
        } finally {
            [$_SERVER['GOOGLE_MAPS_JS_KEY'], $_ENV['GOOGLE_MAPS_JS_KEY']] = $saved;
        }
    }

    public function test_a_region_page_with_a_map_carries_the_maps_policy_without_geolocation(): void
    {
        // GH-98: set per response by LandingPageController; the landing route serves the other pages too.
        $saved = [$_SERVER['GOOGLE_MAPS_JS_KEY'] ?? null, $_ENV['GOOGLE_MAPS_JS_KEY'] ?? null];
        $_SERVER['GOOGLE_MAPS_JS_KEY'] = $_ENV['GOOGLE_MAPS_JS_KEY'] = 'test-key';
        try {
            $venue = DetailVenues::full($this->em);
            $this->em->flush();
            $this->connection->executeStatement("INSERT INTO venue_regions (venue_id, region_id, source, is_primary) SELECT ?, id, 'rule', FALSE FROM regions WHERE slug = 'tessin' ON CONFLICT DO NOTHING", [$venue->id()]);

            foreach (['/tessin' => self::MAPS_POLICY, '/schloss' => self::POLICY, '/zuerich/hochzeitssaal' => self::POLICY] as $url => $policy) {
                $this->client->request('GET', $url);
                $response = $this->client->getResponse();

                self::assertSame(200, $response->getStatusCode(), $url);
                self::assertSame($policy, $response->headers->get('Content-Security-Policy'), $url);
                // geolocation stays closed on all of them.
                $this->assertPlainHeaders($response, $url);
            }
        } finally {
            [$_SERVER['GOOGLE_MAPS_JS_KEY'], $_ENV['GOOGLE_MAPS_JS_KEY']] = $saved;
        }
    }

    public function test_only_the_near_me_route_the_venue_editors_and_the_invitation_screen_opt_into_another_policy(): void
    {
        $router = self::getContainer()->get(RouterInterface::class);
        self::assertInstanceOf(RouterInterface::class, $router);

        $opted = [];
        $editorRoutes = [];
        foreach ($router->getRouteCollection()->all() as $name => $route) {
            if ($route->hasDefault(ContentSecurityPolicy::ROUTE_ATTRIBUTE)) {
                $opted[$name] = $route->getDefault(ContentSecurityPolicy::ROUTE_ATTRIBUTE);
            }
            // #85: a failed card save re-renders the whole editor, address card and pin map included, so every
            // route of the two editors renders `_card_address`.
            $controller = (string) $route->getDefault('_controller');
            if (str_starts_with($controller, VenueEditController::class.'::') || str_starts_with($controller, LocationEditController::class.'::')) {
                $editorRoutes[$name] = ContentSecurityPolicy::PIN_MAP;
            }
        }
        ksort($opted);
        $expected = ['nearby.de' => ContentSecurityPolicy::GOOGLE_MAPS, 'admin_invitations_show' => ContentSecurityPolicy::UPLOADED_VIDEOS] + $editorRoutes;
        ksort($expected);

        self::assertSame($expected, $opted);
        foreach (['admin_locations_edit', 'admin_locations_address', 'portal_location', 'portal_location_save'] as $name) {
            self::assertSame(ContentSecurityPolicy::PIN_MAP, $opted[$name] ?? null, $name);
        }
    }

    public function test_the_venue_editor_opens_the_tile_host_and_the_dashboard_does_not(): void
    {
        $this->logInAs();
        $venue = DetailVenues::full($this->em);
        $this->em->flush();
        $editor = '/admin/locations/'.$venue->number();

        $this->client->request('GET', $editor);
        self::assertResponseIsSuccessful();
        $policy = (string) $this->client->getResponse()->headers->get('Content-Security-Policy');
        self::assertStringContainsString(self::PIN_MAP_IMG_SRC, $policy);
        // The island's script keeps its nonce under the pin-map policy.
        self::assertMatchesRegularExpression("/script-src 'self' 'nonce-[^']+'/", $policy);
        self::assertSame(
            preg_replace("/ 'nonce-[^']+'/", '', $policy),
            str_replace("img-src 'self';", self::PIN_MAP_IMG_SRC, self::POLICY),
        );

        // An empty card POST is not submitted: the editor is re-rendered at 422 with the address card.
        $this->client->request('POST', $editor.'/texte');
        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $this->client->getCrawler()->filter('[data-island="pin-map"]'));
        self::assertStringContainsString(self::PIN_MAP_IMG_SRC, (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));

        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        $policy = (string) $this->client->getResponse()->headers->get('Content-Security-Policy');
        self::assertStringContainsString("img-src 'self';", $policy);
        self::assertStringNotContainsString('wmts.geo.admin.ch', $policy);
    }

    public function test_only_the_invitation_screen_plays_videos_of_our_own(): void
    {
        $this->logInAs();
        $invitation = InvitationFactory::new()->started()->create();

        $this->client->request('GET', '/admin/einladungen/'.$invitation->id());
        self::assertResponseIsSuccessful();
        self::assertSame(self::POLICY."; media-src 'self'", preg_replace("/ 'nonce-[^']+'/", '', (string) $this->client->getResponse()->headers->get('Content-Security-Policy')));

        foreach (['/admin/profi-empfehlungen', '/einladung/'.$invitation->token().'/schritt/1', '/'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
            self::assertStringNotContainsString('media-src', (string) $this->client->getResponse()->headers->get('Content-Security-Policy'), $url);
        }
    }

    public function test_hsts_only_over_https(): void
    {
        $this->client->request('GET', '/health');
        self::assertFalse($this->client->getResponse()->headers->has('Strict-Transport-Security'));

        $this->client->request('GET', '/health', server: ['HTTPS' => 'on']);
        self::assertSame('max-age=31536000', $this->client->getResponse()->headers->get('Strict-Transport-Security'));
    }

    public function test_symfonys_debug_exception_page_has_no_csp(): void
    {
        $this->connection->rollBack();
        self::ensureKernelShutdown();
        $client = self::createClient();

        $client->request('GET', '/location/gibt-es-nicht');

        self::assertResponseStatusCodeSame(404);
        self::assertTrue($client->getResponse()->headers->has('X-Debug-Exception'));
        self::assertFalse($client->getResponse()->headers->has('Content-Security-Policy'));
    }

    private function assertPlainHeaders(Response $response, string $message): void
    {
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'), $message);
        self::assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'), $message);
        self::assertSame('camera=(), microphone=(), geolocation=(), payment=()', $response->headers->get('Permissions-Policy'), $message);
    }
}
