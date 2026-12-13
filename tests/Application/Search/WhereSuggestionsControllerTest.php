<?php

declare(strict_types=1);

namespace App\Tests\Application\Search;

use App\Tests\Integration\Geo\ImportsTownDataset;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * `GET /_search/wo` (#72): the home search's "Wo?" suggestions over the seeded regions and the
 * real towns dataset, hints through the real translator.
 */
final class WhereSuggestionsControllerTest extends WebTestCase
{
    use ImportsTownDataset;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    public function test_vierwald_answers_the_lake_with_its_hint(): void
    {
        self::assertSame(
            ['type' => 'lake', 'label' => 'Vierwaldstättersee', 'hint' => 'See', 'value' => 'region:vierwaldstaettersee'],
            $this->suggestions('/_search/wo?q=Vierwald')[0],
        );
    }

    public function test_a_postcode_answers_kriens_with_the_town_hint(): void
    {
        $first = $this->suggestions('/_search/wo?q=6010')[0];

        self::assertSame('town', $first['type']);
        self::assertSame('6010 Kriens', $first['label']);
        self::assertSame('Ort', $first['hint']);
        self::assertMatchesRegularExpression('/^town:[0-9a-f-]{36}$/', (string) $first['value']);
    }

    public function test_a_region_has_the_region_hint(): void
    {
        $first = $this->suggestions('/_search/wo?q=Luzern')[0];

        self::assertSame(['type' => 'region', 'label' => 'Luzern', 'hint' => 'Region', 'value' => 'region:luzern'], $first);
    }

    #[DataProvider('nothing')]
    public function test_input_without_suggestions_gives_an_empty_list(string $uri): void
    {
        self::assertSame([], $this->suggestions($uri));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nothing(): iterable
    {
        yield 'punctuation' => ['/_search/wo?q=--'];
        yield 'non-latin' => ['/_search/wo?q='.rawurlencode('日本')];
        yield 'empty' => ['/_search/wo?q='];
        yield 'missing' => ['/_search/wo'];
    }

    public function test_an_array_query_gives_an_empty_list(): void
    {
        self::assertSame([], $this->suggestions('/_search/wo?q[]=x'));
    }

    public function test_headers(): void
    {
        $this->client->request('GET', '/_search/wo?q=Vierwald');
        $response = $this->client->getResponse();

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');
        $cacheControl = (string) $response->headers->get('Cache-Control');
        self::assertStringContainsString('public', $cacheControl);
        self::assertStringContainsString('max-age=3600', $cacheControl);
        self::assertStringContainsString('s-maxage=86400', $cacheControl);
        self::assertFalse($response->headers->has('Set-Cookie'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function suggestions(string $uri): array
    {
        $this->client->request('GET', $uri);
        self::assertResponseIsSuccessful();

        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertSame(['suggestions'], array_keys($data));
        self::assertIsList($data['suggestions']);

        /** @var list<array<string, mixed>> $suggestions */
        $suggestions = $data['suggestions'];

        return $suggestions;
    }
}
