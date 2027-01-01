<?php

declare(strict_types=1);

namespace App\Tests\Application\Shared;

use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Contributions\QuestionnaireFields;
use App\Tests\Support\Contributions\QuestionnaireFiles;
use App\Tests\Support\Http\PublicRouteFixtures;
use App\Tests\Support\Inquiries\InquiryFormFields;
use App\Tests\Support\Portal\PackageRequestFields;
use App\Tests\Support\Venues\DetailVenues;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * S10, ADM-6: only /admin ever starts a session. This walks every other route with real parameters
 * and all its methods, so a new public route is covered or fails here, never skipped.
 *
 * The jar carries a Merkliste cookie written by JS: the routes that may answer it can, and a cached
 * page must not. A public page that started a session would answer `private`, which the
 * cacheable check catches; the session itself is saved and closed before the test can look at it,
 * so its usage index is what proves it was touched.
 */
final class PublicPagesStartNoSessionTest extends WebTestCase
{
    use AdminSession;
    use ClockSensitiveTrait;
    use Factories;
    use PublicRouteFixtures;

    /** Not part of a production build. */
    public const DEV_ONLY = ['_styleguide'];

    /** The `/_` routes that are public on purpose. */
    private const INTERNAL_ROUTES = ['_search_count', '_search_pins', '_search_places', '_search_where', 'home_search', '_stats_collect'];

    /** The only routes that may answer with a cookie; each answers `private, no-store`. */
    private const COOKIE_ROUTES = ['merkliste', 'merkliste_toggle', 'merkliste_sync'];

    /** The routes outside the shared cache. Every other 2xx/3xx GET is `public` with an `s-maxage`. */
    private const PRIVATE_ROUTES = [...self::COOKIE_ROUTES, 'venue_phone', 'inquiry_submit', 'legacy_inquiry_submit', 'inquiry_batch_submit', 'portal_offer_request', 'portal_backlink_submit', 'health', '_stats_collect', 'invitation', 'invitation_step', 'invitation_file', 'invitation_video', 'invitation_video_piece', 'invitation_thanks', 'invitation_fallback', 'crm_offer', 'crm_offer_fallback', 'billing_connection_return'];

    public function test_no_public_page_starts_a_session_or_sets_a_cookie(): void
    {
        self::mockTime(self::FROZEN_NOW);
        $data = $this->seedPublicRoutes();
        $this->client->getCookieJar()->set(new Cookie('merkliste', $data['number'].',', null, '/', 'localhost'));

        $parameters = [
            'venue_show' => [['slug' => DetailVenues::FULL_SLUG], ['slug' => self::HISTORY_SLUG]],
            'venue_markdown' => [['slug' => DetailVenues::FULL_SLUG], ['slug' => self::HISTORY_SLUG]],
            'venue_phone' => [['slug' => DetailVenues::FULL_SLUG]],
            'inquiry_submit' => [['slug' => DetailVenues::FULL_SLUG]],
            // #64: the old paths. Their redirects are public, the old telefon path too; the old POST is no-store.
            'legacy_venue_show' => [['slug' => DetailVenues::FULL_SLUG], ['slug' => self::HISTORY_SLUG]],
            'legacy_venue_markdown' => [['slug' => DetailVenues::FULL_SLUG], ['slug' => self::HISTORY_SLUG]],
            'legacy_venue_phone' => [['slug' => DetailVenues::FULL_SLUG], ['slug' => self::HISTORY_SLUG]],
            'legacy_inquiry_submit' => [['slug' => DetailVenues::FULL_SLUG]],
            'listing_landing' => [['slug' => 'zuerich'], ['slug' => $data['kind']]],
            'listing_landing_combo' => [['region' => 'zuerich']],
            'guide' => [['slug' => $data['guide']]],
            'expert_report' => [['slug' => $data['report']]],
            'guide_author' => [['slug' => $data['author']]],
            'invitation' => [['token' => $data['invitation']]],
            'invitation_step' => [['token' => $data['invitation'], 'step' => 1]],
            'invitation_file' => [['token' => $data['invitation'], 'file' => $data['file'], 'variant' => 'original']],
            'invitation_video' => [['token' => $data['invitation']]],
            'invitation_video_piece' => [['token' => $data['invitation'], 'file' => $data['video']]],
            'invitation_thanks' => [['token' => $data['invitation']]],
            'invitation_fallback' => [['token' => $data['invitation'], 'rest' => 'x']],
            'crm_offer' => [['token' => $data['offer']]],
            'crm_offer_fallback' => [['token' => $data['offer'], 'rest' => 'x']],
            // #66: v1's landing paths: a canton, a kind without a page, a town of the dataset.
            'legacy_listing_landing' => [['slug' => 'zuerich'], ['slug' => 'besondere']],
            'legacy_listing_town' => [['canton' => 'zuerich', 'town' => 'zuerich']],
            'sitemap_venues' => [['n' => 1]],
            'merkliste_toggle' => [['number' => $data['number']]],
            // #74: the batch page with a venue and without, and its confirmation, which answers only signed.
            'inquiry_batch' => [[], ['nr' => [$data['number']]]],
            'inquiry_batch_sent' => [['nr' => [$data['number']]]],
        ];
        $posted = ['_token' => 'csrf-token'] + InquiryFormFields::valid(['started' => $data['started']]);
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $signer = self::getContainer()->get(UriSigner::class);
        self::assertInstanceOf(UriSigner::class, $signer);
        $walked = [];

        foreach ($router->getRouteCollection()->all() as $name => $route) {
            $canonical = $route->getDefault('_canonical_route') ?? $name;
            \assert(\is_string($canonical));
            if (self::isBehindAFirewall($route) || \in_array($canonical, self::DEV_ONLY, true)) {
                continue;
            }
            if (str_starts_with($route->getPath(), '/_') && !\in_array($canonical, self::INTERNAL_ROUTES, true)) {
                self::fail("Add {$canonical} to DEV_ONLY or INTERNAL_ROUTES.");
            }

            $required = array_diff($route->compile()->getPathVariables(), array_keys($route->getDefaults()));
            if ([] !== $required && !isset($parameters[$canonical])) {
                self::fail("Add {$canonical} to PARAMETERS.");
            }

            foreach ($parameters[$canonical] ?? [[]] as $sample) {
                foreach ($route->getMethods() ?: ['GET'] as $method) {
                    $url = $router->generate($name, $sample);
                    $this->walk($canonical, $method, 'inquiry_batch_sent' === $canonical ? $signer->sign('http://localhost'.$url) : $url, $posted, $data['number']);
                }
            }
            $walked[] = $canonical;
        }

        self::assertSame([], array_diff(array_keys($parameters), $walked));
        self::assertSame([], array_diff(self::PRIVATE_ROUTES, $walked));
    }

    /**
     * @param array<string, mixed> $posted
     */
    private function walk(string $route, string $method, string $url, array $posted, int $number): void
    {
        $label = $method.' '.$url;
        $files = [];
        if ('invitation_video_piece' === $route) {
            $path = tempnam(sys_get_temp_dir(), 'piece-');
            self::assertIsString($path);
            file_put_contents($path, QuestionnaireFiles::mp4());
            $files = ['piece' => new UploadedFile($path, 'blob', null, null, true)];
        }
        $this->client->request($method, $url, 'POST' === $method ? self::posted($route, $posted, $number) : [], $files, ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        if (isset($path)) {
            unlink($path);
        }
        $response = $this->client->getResponse();
        $request = $this->client->getRequest();

        self::assertLessThan(400, $response->getStatusCode(), $label.' answers from a real parameter.');

        $session = $request->hasSession() ? $request->getSession() : null;
        self::assertFalse($session?->isStarted() ?? false, $label.' starts no session.');
        if ($session instanceof Session) {
            self::assertSame(0, $session->getUsageIndex(), $label.' never touches the session.');
        }
        self::assertFalse($request->cookies->has('PHPSESSID'), $label);

        if (\in_array($route, self::COOKIE_ROUTES, true)) {
            self::assertTrue($response->headers->hasCacheControlDirective('private'), $label.' is private.');
            self::assertTrue($response->headers->hasCacheControlDirective('no-store'), $label.' has no-store.');
        } else {
            self::assertSame([], $response->headers->getCookies(), $label.' sets no cookie.');
        }

        if ('GET' === $method && !\in_array($route, self::PRIVATE_ROUTES, true)) {
            self::assertTrue($response->headers->hasCacheControlDirective('public'), $label.' is public.');
            self::assertTrue($response->headers->hasCacheControlDirective('s-maxage'), $label.' has an s-maxage.');
        }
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
    private static function posted(string $route, array $inquiryBody, int $number): array
    {
        return match ($route) {
            'inquiry_batch_submit' => $inquiryBody + ['nr' => [(string) $number]],
            'crm_offer' => ['offer_confirmation' => ['_token' => 'csrf-token']],
            'invitation_step' => QuestionnaireFields::step(1),
            'invitation_video' => ['name' => 'Fest.mp4', 'size' => '1000'],
            'invitation_video_piece' => ['offset' => '0'],
            'portal_offer_request' => ['_token' => 'csrf-token'] + PackageRequestFields::valid(),
            'portal_backlink_submit' => ['partner_submission' => ['website' => 'https://spam.example', '_token' => 'csrf-token']],
            default => $inquiryBody,
        };
    }

    private static function isBehindAFirewall(Route $route): bool
    {
        return 1 === preg_match('#^/(admin|konto)(/|$)#', $route->getPath());
    }

    public function test_a_logged_in_staff_member_stays_anonymous_on_public_pages(): void
    {
        $staff = $this->createStaff();
        self::assertIsString($staff['secret']);
        $this->logInFully($staff['user'], $staff['secret']);
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        $cookies = $this->client->getCookieJar()->all();
        self::assertNotEmpty($cookies);
        foreach ($cookies as $cookie) {
            self::assertSame('/admin', $cookie->getPath());
        }

        $this->client->request('GET', '/');

        self::assertSame([], $this->client->getResponse()->headers->getCookies());
        self::assertSame([], $this->client->getRequest()->cookies->all());
    }
}
