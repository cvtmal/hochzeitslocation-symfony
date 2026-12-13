<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal;

use App\Portal\PartnerLinkChecker;
use App\Portal\ValueObject\PartnerLinkState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * PartnerLinkChecker (#84, R-51): a link to the site's host, bare or www, counts; text, a look-alike host, an error
 * answer, a timeout, a foreign scheme, a link past the first megabyte and a private address do not.
 */
final class PartnerLinkCheckerTest extends TestCase
{
    private const string SITE = 'https://www.hochzeitslocation.ch';

    /**
     * @return iterable<string, array{string, PartnerLinkState}>
     */
    public static function pages(): iterable
    {
        yield 'https www link' => ['<a href="https://www.hochzeitslocation.ch/">Badge</a>', PartnerLinkState::Found];
        yield 'http bare link with a path' => ['<a class="x" href=\'http://hochzeitslocation.ch/locations/schloss\'>x</a>', PartnerLinkState::Found];
        yield 'upper case, unquoted' => ['<A HREF=https://WWW.Hochzeitslocation.CH/partner>x</A>', PartnerLinkState::Found];
        yield 'protocol-relative' => ['<a href="//www.hochzeitslocation.ch/">x</a>', PartnerLinkState::Found];
        yield 'mention in text only' => ['<p>Wir sind auf www.hochzeitslocation.ch</p>', PartnerLinkState::NotFound];
        yield 'look-alike host' => ['<a href="https://hochzeitslocation.ch.evil.example/">x</a>', PartnerLinkState::NotFound];
        yield 'host as a path' => ['<a href="https://evil.example/hochzeitslocation.ch">x</a>', PartnerLinkState::NotFound];
        yield 'foreign scheme' => ['<a href="ftp://www.hochzeitslocation.ch/">x</a>', PartnerLinkState::NotFound];
    }

    #[DataProvider('pages')]
    public function test_it_finds_only_a_real_link_to_the_site(string $html, PartnerLinkState $expected): void
    {
        $checker = new PartnerLinkChecker(new MockHttpClient(new MockResponse($html)), self::SITE);

        self::assertSame($expected, $checker->check('https://partner.example/'));
    }

    public function test_it_sends_one_get_with_its_user_agent_and_limits(): void
    {
        $sent = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$sent): ResponseInterface {
            $sent[] = [$method, $url, $options];

            return new MockResponse('<a href="https://www.hochzeitslocation.ch/">x</a>');
        });

        (new PartnerLinkChecker($client, self::SITE))->check('https://partner.example/ueber-uns');

        self::assertCount(1, $sent);
        [$method, $url, $options] = $sent[0];
        self::assertSame('GET', $method);
        self::assertSame('https://partner.example/ueber-uns', $url);
        self::assertContains('User-Agent: hochzeitslocation.ch Linkpruefung', $options['headers']);
        self::assertSame(10.0, (float) $options['timeout']);
        self::assertSame(20.0, (float) $options['max_duration']);
    }

    public function test_an_error_answer_is_not_found(): void
    {
        $checker = new PartnerLinkChecker(
            new MockHttpClient(new MockResponse('<a href="https://www.hochzeitslocation.ch/">x</a>', ['http_code' => 404])),
            self::SITE,
        );

        self::assertSame(PartnerLinkState::NotFound, $checker->check('https://partner.example/'));
    }

    public function test_a_timeout_is_not_found(): void
    {
        $checker = new PartnerLinkChecker(new MockHttpClient(new MockResponse('', ['error' => 'timeout'])), self::SITE);

        self::assertSame(PartnerLinkState::NotFound, $checker->check('https://partner.example/'));
    }

    public function test_a_website_that_is_not_http_is_not_fetched(): void
    {
        $client = new MockHttpClient([]);
        $checker = new PartnerLinkChecker($client, self::SITE);

        self::assertSame(PartnerLinkState::NotFound, $checker->check('ftp://partner.example/'));
        self::assertSame(PartnerLinkState::NotFound, $checker->check('javascript:alert(1)'));
        self::assertSame(0, $client->getRequestsCount());
    }

    public function test_a_link_after_the_first_megabyte_is_not_read(): void
    {
        $link = '<a href="https://www.hochzeitslocation.ch/">x</a>';
        $within = new PartnerLinkChecker(new MockHttpClient(new MockResponse(str_repeat(' ', PartnerLinkChecker::MAX_BYTES - 100).$link)), self::SITE);
        $past = new PartnerLinkChecker(new MockHttpClient(new MockResponse(str_repeat(' ', PartnerLinkChecker::MAX_BYTES).$link)), self::SITE);

        self::assertSame(PartnerLinkState::Found, $within->check('https://partner.example/'));
        self::assertSame(PartnerLinkState::NotFound, $past->check('https://partner.example/'));
    }

    public function test_a_private_address_is_never_requested(): void
    {
        $mock = new MockHttpClient([new MockResponse('<a href="https://www.hochzeitslocation.ch/">x</a>')]);
        $checker = new PartnerLinkChecker(new NoPrivateNetworkHttpClient($mock), self::SITE);

        self::assertSame(PartnerLinkState::NotFound, $checker->check('http://127.0.0.1/'));
        self::assertSame(0, $mock->getRequestsCount());
    }

    /**
     * MockResponse never reports a `redirect_url`, so a mock cannot drive NoPrivateNetworkHttpClient's per-hop check
     * (Symfony's own tests cover that hop); what is proved here is that a redirect left at the end is "not found"
     * and that the private target is never requested.
     */
    public function test_a_redirect_to_a_private_address_is_not_found(): void
    {
        $mock = new MockHttpClient([
            new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location' => 'http://10.0.0.5/']]),
            new MockResponse('<a href="https://www.hochzeitslocation.ch/">x</a>'),
        ]);
        $checker = new PartnerLinkChecker(new NoPrivateNetworkHttpClient($mock), self::SITE);

        self::assertSame(PartnerLinkState::NotFound, $checker->check('http://1.1.1.1/'));
        self::assertSame(1, $mock->getRequestsCount());
    }
}
