<?php

declare(strict_types=1);

namespace App\Tests\Support\Http;

use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * swisstopo's SearchServer in tests (#85): WixImageResponses hands it every request to
 * api3.geo.admin.ch, so no test reaches swisstopo. A test registers an answer for a search text
 * ("Sonnenbergstrasse 12 6010 Kriens"); any other request gets `{"results":[]}`, a miss, so a
 * save that nobody prepared falls back to the town centre and throws nothing.
 *
 * The registry is static, because the transport is built inside the container, which a test
 * may boot after it registered. A test that registers calls reset() in its setUp and tearDown.
 */
final class SwisstopoSearchResponses
{
    public const string HOST = 'https://api3.geo.admin.ch/';

    /** @var array<string, array{float, float}> search text → lat, lng */
    private static array $answers = [];

    /** @var list<string> the search texts asked, in order */
    private static array $requested = [];

    public static function answer(string $searchText, float $lat, float $lng): void
    {
        self::$answers[$searchText] = [$lat, $lng];
    }

    public static function reset(): void
    {
        self::$answers = [];
        self::$requested = [];
    }

    /**
     * @return list<string> the search texts asked since the last reset()
     */
    public static function requested(): array
    {
        return self::$requested;
    }

    public static function handles(string $url): bool
    {
        return str_starts_with($url, self::HOST);
    }

    public static function respond(string $url): ResponseInterface
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        $searchText = \is_string($query['searchText'] ?? null) ? $query['searchText'] : '';
        self::$requested[] = $searchText;

        $answer = self::$answers[$searchText] ?? null;
        if (null === $answer) {
            return new JsonMockResponse(['results' => []]);
        }

        // The shape of a live hit (external-check §4): `<b>` around ZIP and town, lat/lon in WGS84.
        return new JsonMockResponse(['results' => [[
            'id' => 1,
            'weight' => 100,
            'attrs' => [
                'origin' => 'address',
                'label' => $searchText,
                'lat' => $answer[0],
                'lon' => $answer[1],
                'x' => $answer[1],
                'y' => $answer[0],
            ],
        ]]]);
    }
}
