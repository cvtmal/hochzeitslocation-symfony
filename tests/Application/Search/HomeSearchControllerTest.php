<?php

declare(strict_types=1);

namespace App\Tests\Application\Search;

use App\Search\ReadModel\KnownTermsQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Tests\Integration\Geo\ImportsTownDataset;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * `GET /_search/suche` (#72, D1, D2): the home search's one target, a 302 to a landing page or to
 * `/locations`. Locations are compared parsed, never by the byte order of `kind[0]`.
 */
final class HomeSearchControllerTest extends WebTestCase
{
    use ImportsTownDataset;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    /**
     * @param array<string, mixed> $expectedQuery
     */
    #[DataProvider('targets')]
    public function test_the_search_redirects_to_its_target(string $query, string $expectedPath, array $expectedQuery): void
    {
        [$path, $parameters] = $this->target('/_search/suche?'.$query);

        self::assertSame($expectedPath, $path);
        self::assertSame($expectedQuery, $parameters);
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>}>
     */
    public static function targets(): iterable
    {
        yield 'js off: typed region' => ['wo=Vierwald', '/vierwaldstaettersee', []];
        yield 'js off: alias of a region' => ['wo=Innerschweiz', '/zentralschweiz', []];
        yield 'chosen region wins over the text' => ['ort=region:vierwaldstaettersee&wo=x', '/vierwaldstaettersee', []];
        yield 'region with hall and its combo page' => ['ort=region:zuerich&kind=hall', '/zuerich/hochzeitssaal', []];
        yield 'region with hall and guests' => ['ort=region:zuerich&kind=hall&guests=100', '/locations', ['region' => 'zuerich', 'kind' => ['hall'], 'guests' => '100']];
        yield 'region with hall, no combo page' => ['ort=region:luzern&kind=hall', '/locations', ['region' => 'luzern', 'kind' => ['hall']]];
        yield 'region with castle' => ['ort=region:luzern&kind=castle', '/locations', ['region' => 'luzern', 'kind' => ['castle']]];
        yield 'kind alone' => ['wo=&kind=castle', '/locations', ['kind' => ['castle']]];
        yield 'all empty' => ['wo=&ort=&kind=&guests=', '/locations', []];
        yield 'nothing at all' => ['', '/locations', []];
        yield 'text without a suggestion' => ['wo=Qxzqxz', '/locations', ['q' => 'Qxzqxz']];
        yield 'tampered ort falls back to the text' => ['ort=region:nope&wo=Luzern', '/luzern', []];
        yield 'unknown kind and guests are ignored' => ['kind=nonsense&guests=7', '/locations', []];
        yield 'region with a topic' => ['ort=region:zuerich&setting[]=lake', '/locations', ['region' => 'zuerich', 'setting' => ['lake']]];
        yield 'region with hall and a topic' => ['ort=region:zuerich&kind=hall&amenity[]=overnight', '/locations', ['region' => 'zuerich', 'kind' => ['hall'], 'amenity' => ['overnight']]];
        yield 'topics of every group' => ['setting[]=mountains&setting[]=lake&ceremony[]=free_ceremony&amenity[]=outdoor_dining', '/locations', ['setting' => ['lake', 'mountains'], 'ceremony' => ['free_ceremony'], 'amenity' => ['outdoor_dining']]];
        yield 'unknown topics keep the landing page' => ['ort=region:zuerich&setting[]=nonsense&ceremony[][]=x&amenity=', '/zuerich', []];
        yield 'other listing parameters are not passed on' => ['setting[]=lake&style[]=rustic&page=3', '/locations', ['setting' => ['lake']]];
        yield 'array parameters count as absent' => ['wo[]=x&ort[]=region:luzern&kind[]=hall&guests[]=100', '/locations', []];
    }

    public function test_a_postcode_opens_the_list_around_kriens(): void
    {
        [$path, $parameters] = $this->target('/_search/suche?wo=6010');

        self::assertSame('/locations', $path);
        self::assertSame(['place' => $this->kriensId()], $parameters);
    }

    public function test_a_chosen_town_keeps_the_guests(): void
    {
        [$path, $parameters] = $this->target('/_search/suche?ort=town:'.$this->kriensId().'&guests=100');

        self::assertSame('/locations', $path);
        self::assertSame(['place' => $this->kriensId(), 'guests' => '100'], $parameters);
    }

    public function test_headers(): void
    {
        $this->client->request('GET', '/_search/suche?wo=Vierwald');
        $response = $this->client->getResponse();

        self::assertResponseStatusCodeSame(302);
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');
        $cacheControl = (string) $response->headers->get('Cache-Control');
        self::assertStringContainsString('public', $cacheControl);
        self::assertStringContainsString('max-age=3600', $cacheControl);
        self::assertStringContainsString('s-maxage=86400', $cacheControl);
        self::assertFalse($response->headers->has('Set-Cookie'));
    }

    public function test_following_a_postcode_lists_around_kriens(): void
    {
        $this->client->followRedirects();
        $this->client->request('GET', '/_search/suche?wo=6010');

        self::assertResponseIsSuccessful();
        self::assertSame('/locations', $this->client->getRequest()->getPathInfo());
        $terms = self::getContainer()->get(KnownTermsQuery::class);
        self::assertInstanceOf(KnownTermsQuery::class, $terms);
        $criteria = SearchCriteria::fromQuery($this->client->getRequest()->query, $terms->all());
        self::assertSame($this->kriensId(), $criteria->place);
        self::assertSame(SearchCriteria::DEFAULT_RADIUS, $criteria->radius);
    }

    public function test_following_vierwald_opens_the_lake_page(): void
    {
        $this->client->followRedirects();
        $this->client->request('GET', '/_search/suche?wo=Vierwald');

        self::assertResponseIsSuccessful();
        self::assertSame('/vierwaldstaettersee', $this->client->getRequest()->getPathInfo());
    }

    /**
     * @return array{string, array<string, mixed>}
     */
    private function target(string $uri): array
    {
        $this->client->request('GET', $uri);
        self::assertResponseStatusCodeSame(302);

        $location = (string) $this->client->getResponse()->headers->get('Location');
        $path = parse_url($location, \PHP_URL_PATH);
        self::assertIsString($path);
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);
        $parameters = [];
        foreach ($query as $key => $value) {
            $parameters[(string) $key] = $value;
        }

        return [$path, $parameters];
    }

    private function kriensId(): string
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $id = $connection->fetchOne("SELECT id FROM towns WHERE zip = '6010' AND name = 'Kriens'");
        self::assertIsString($id);

        return $id;
    }
}
