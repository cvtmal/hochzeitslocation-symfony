<?php

declare(strict_types=1);

namespace App\Portal;

use App\Portal\ValueObject\PartnerLinkState;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Looks for a link to this site on a partner's website (#84, R-51): one GET, at most three redirects, 10 s idle and
 * 20 s in all, the first megabyte of the body. The client is `app.partner_link_client`, a `NoPrivateNetworkHttpClient`,
 * so a private or reserved address, on the first hop or after a redirect, is a transport error and counts as "not
 * found". Every failure is "not found": the queue shows it, staff decide.
 */
final class PartnerLinkChecker
{
    public const int MAX_BYTES = 1_048_576;

    private const string HREF = '/\bhref\s*=\s*["\']?([^"\'\s>]+)/i';

    private readonly string $siteHost;

    public function __construct(
        #[Autowire(service: 'app.partner_link_client')]
        private readonly HttpClientInterface $client,
        #[Autowire(env: 'DEFAULT_URI')]
        string $defaultUri,
    ) {
        $this->siteHost = self::bareHost((string) parse_url($defaultUri, \PHP_URL_HOST));
    }

    public function check(string $website): PartnerLinkState
    {
        if (!\in_array(strtolower((string) parse_url($website, \PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return PartnerLinkState::NotFound;
        }

        try {
            $response = $this->client->request('GET', $website, [
                'timeout' => 10,
                'max_duration' => 20,
                'max_redirects' => 3,
                'headers' => ['User-Agent' => 'hochzeitslocation.ch Linkpruefung'],
            ]);

            $body = '';
            foreach ($this->client->stream($response) as $chunk) {
                if ($chunk->isFirst() && 2 !== intdiv($response->getStatusCode(), 100)) {
                    $response->cancel();

                    return PartnerLinkState::NotFound;
                }
                $body .= $chunk->getContent();
                if (\strlen($body) >= self::MAX_BYTES) {
                    $response->cancel();
                    $body = substr($body, 0, self::MAX_BYTES);
                    break;
                }
            }
        } catch (TransportExceptionInterface|HttpExceptionInterface) {
            return PartnerLinkState::NotFound;
        }

        return $this->linksHere($body) ? PartnerLinkState::Found : PartnerLinkState::NotFound;
    }

    private function linksHere(string $html): bool
    {
        if ('' === $this->siteHost || false === preg_match_all(self::HREF, $html, $matches)) {
            return false;
        }

        foreach ($matches[1] as $href) {
            $url = html_entity_decode($href, \ENT_QUOTES | \ENT_HTML5);
            $parts = parse_url($url);
            if (false === $parts || !isset($parts['host'])) {
                continue;
            }
            $scheme = strtolower($parts['scheme'] ?? '');
            if (!\in_array($scheme, ['', 'http', 'https'], true)) {
                continue;
            }
            if (self::bareHost($parts['host']) === $this->siteHost) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lower case, without a trailing dot and without `www.`, so the bare and the www host both count.
     */
    private static function bareHost(string $host): string
    {
        $host = rtrim(strtolower($host), '.');

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }
}
