<?php

declare(strict_types=1);

namespace App\Tests\Unit\Geo;

use App\Geo\SwisstopoGeocoder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SwisstopoGeocoderTest extends TestCase
{
    private const string BASE = 'https://api3.geo.admin.ch';

    /** The live answer for "Städtle 1 9490 Vaduz" of 2026-12-13, trimmed (external-check §4). */
    private const array VADUZ = ['results' => [[
        'id' => 1,
        'weight' => 100,
        'attrs' => [
            'origin' => 'address',
            'detail' => 'staedtle 1 9490 vaduz 7001 vaduz ch',
            'label' => 'Städtle 1 <b>9490 Vaduz</b>',
            'lat' => 47.14118576049805,
            'lon' => 9.521305084228516,
            'x' => 9.521305084228516,
            'y' => 47.14118576049805,
            'featureId' => '299001764_1',
        ],
    ]]];

    public function test_a_hit_gives_the_rounded_point_and_the_plain_label(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$requests): JsonMockResponse {
            $requests[] = [$method, $url];

            return new JsonMockResponse(self::VADUZ);
        }, self::BASE);

        $point = (new SwisstopoGeocoder($client))->locate('Städtle 1', '9490', 'Vaduz');

        self::assertNotNull($point);
        self::assertSame(47.141186, $point->lat);
        self::assertSame(9.521305, $point->lng);
        self::assertSame('Städtle 1 9490 Vaduz', $point->label);
        self::assertCount(1, $requests);
        [$method, $url] = $requests[0];
        self::assertSame('GET', $method);
        self::assertStringStartsWith(self::BASE.'/rest/services/api/SearchServer?', $url);
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        self::assertSame([
            'searchText' => 'Städtle 1 9490 Vaduz',
            'type' => 'locations',
            'origins' => 'address',
            'sr' => '4326',
            'limit' => '1',
        ], $query);
    }

    public function test_the_search_text_collapses_blanks(): void
    {
        $urls = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$urls): JsonMockResponse {
            $urls[] = $url;

            return new JsonMockResponse(self::VADUZ);
        }, self::BASE);

        (new SwisstopoGeocoder($client))->locate("  Städtle  1\n", '9490', 'Vaduz ');

        parse_str((string) parse_url($urls[0], \PHP_URL_QUERY), $query);
        self::assertSame('Städtle 1 9490 Vaduz', $query['searchText']);
    }

    public function test_a_fuzzy_answer_is_a_miss(): void
    {
        // "Sonnenbergstrasse 12 6010 Kriens" came back as "Bergstrasse 12" (external-check §4).
        $client = new MockHttpClient(new JsonMockResponse(['fuzzy' => 'true', 'results' => [[
            'attrs' => ['label' => 'Bergstrasse 12 <b>6010 Kriens</b>', 'lat' => 47.03826904296875, 'lon' => 8.282266616821289],
        ]]]), self::BASE);

        self::assertNull((new SwisstopoGeocoder($client))->locate('Sonnenbergstrasse 12', '6010', 'Kriens'));
    }

    public function test_no_result_is_a_miss(): void
    {
        $client = new MockHttpClient(new JsonMockResponse(['results' => []]), self::BASE);

        self::assertNull((new SwisstopoGeocoder($client))->locate('Nirgendweg 1', '6010', 'Kriens'));
    }

    public function test_a_hit_outside_the_box_is_a_miss(): void
    {
        $client = new MockHttpClient(new JsonMockResponse(['results' => [[
            'attrs' => ['label' => 'Somewhere', 'lat' => 48.2, 'lon' => 8.3],
        ]]]), self::BASE);

        self::assertNull((new SwisstopoGeocoder($client))->locate('Hauptstrasse 1', '8000', 'Zürich'));
    }

    public function test_a_hit_without_coordinates_is_a_miss(): void
    {
        $client = new MockHttpClient(new JsonMockResponse(['results' => [['attrs' => ['label' => 'Städtle 1']]]]), self::BASE);

        self::assertNull((new SwisstopoGeocoder($client))->locate('Städtle 1', '9490', 'Vaduz'));
    }

    public function test_a_429_is_a_miss(): void
    {
        $client = new MockHttpClient(new JsonMockResponse(['error' => 'too many'], ['http_code' => 429]), self::BASE);

        self::assertNull((new SwisstopoGeocoder($client))->locate('Städtle 1', '9490', 'Vaduz'));
    }

    public function test_a_server_error_is_a_miss(): void
    {
        $client = new MockHttpClient(new MockResponse('oops', ['http_code' => 503]), self::BASE);

        self::assertNull((new SwisstopoGeocoder($client))->locate('Städtle 1', '9490', 'Vaduz'));
    }

    public function test_a_transport_error_is_a_miss(): void
    {
        $client = new MockHttpClient(static fn (): MockResponse => throw new TransportException('Idle timeout reached.'), self::BASE);

        self::assertNull((new SwisstopoGeocoder($client))->locate('Städtle 1', '9490', 'Vaduz'));
    }

    public function test_a_body_that_is_no_json_is_a_miss(): void
    {
        $client = new MockHttpClient(new MockResponse('<html>maintenance</html>', ['response_headers' => ['content-type' => 'text/html']]), self::BASE);

        self::assertNull((new SwisstopoGeocoder($client))->locate('Städtle 1', '9490', 'Vaduz'));
    }
}
