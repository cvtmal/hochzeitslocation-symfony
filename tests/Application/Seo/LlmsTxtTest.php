<?php

declare(strict_types=1);

namespace App\Tests\Application\Seo;

use App\Tests\Support\Http\PublicRouteFixtures;
use App\Tests\Support\Venues\DetailVenues;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

/**
 * `/llms.txt` (llmstxt.org): H1, summary quote, H2 sections of `- [name](url): note`, "Optional"
 * last, and every link one that answers 200.
 */
final class LlmsTxtTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use PublicRouteFixtures;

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

    public function test_the_file_follows_the_llms_txt_shape(): void
    {
        $data = $this->seedPublicRoutes();

        $body = $this->llmsTxt();

        self::assertSame('text/plain; charset=UTF-8', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringStartsWith("# Hochzeitslocation\n\n> Hochzeitslocations in der ganzen Schweiz", $body);
        self::assertStringEndsWith("](http://localhost/datenschutz)\n- [AGB](http://localhost/agb)\n", $body);
        self::assertSame(
            ['## Suche', '## Regionen', '## Location-Arten', '## Locations', '## Hochzeitstipps', '## Location-Empfehlungen', '## Optional'],
            array_values(preg_grep('/^## /', explode("\n", $body)) ?: []),
        );
        self::assertStringContainsString("\n- [Startseite](http://localhost/): ", $body);
        self::assertStringContainsString("\n- [Alle Hochzeitslocations](http://localhost/locations): ", $body);
        self::assertStringContainsString("\n- [Rapperswil](http://localhost/rapperswil): 5 Locations\n- [Zürich](http://localhost/zuerich): 11 Locations\n- [Zürichsee](http://localhost/zuerichsee): 6 Locations\n", $body);
        self::assertStringContainsString('](http://localhost/'.$data['kind'].'): 6 Locations', $body);
        self::assertStringNotContainsString('hochzeitslocations', $body);
        self::assertMatchesRegularExpression(
            '~\n- \[Schloss Seeblick\]\(http://localhost/location/'.DetailVenues::FULL_SLUG.'\.md\): \d{4} Zürich, Kanton Zürich, bis 300 Personen\n~',
            $body,
        );
        self::assertStringContainsString("\n## Hochzeitstipps\n\n- [Hochzeitstipps](http://localhost/ratgeber): ", $body);
        self::assertStringContainsString("\n- [Über uns](http://localhost/ueber-uns): ", $body);
        self::assertStringContainsString("\n## Location-Empfehlungen\n\n- [Location-Empfehlungen](http://localhost/profi-empfehlungen): ", $body);
        self::assertStringContainsString("\n## Optional\n\n- [Für Locations](http://localhost/fuer-locations): ", $body);
        self::assertStringContainsString("\n- [Sitemap](http://localhost/sitemap.xml): ", $body);
    }

    public function test_only_indexable_landing_pages_with_enough_venues_are_listed(): void
    {
        $this->seedPublicRoutes();
        $this->connection->executeStatement("UPDATE landing_pages SET indexable = FALSE WHERE slug = 'zuerich'");

        $body = $this->llmsTxt();

        self::assertStringNotContainsString('](http://localhost/zuerich)', $body);
        self::assertStringContainsString('](http://localhost/schloss): ', $body);
        self::assertStringNotContainsString('](http://localhost/bern)', $body, 'Bern has one unpublished venue.');
    }

    public function test_a_liechtenstein_venue_is_noted_without_kanton(): void
    {
        DetailVenues::inCantonOnly('remise-vaduz', 'Remise Vaduz', 'li');

        self::assertStringContainsString('remise-vaduz.md): Liechtenstein, bis 80 Personen'."\n", $this->llmsTxt());
    }

    public function test_every_link_answers_200_and_an_unpublished_venue_is_not_listed(): void
    {
        $data = $this->seedPublicRoutes();
        $body = $this->llmsTxt();

        self::assertStringNotContainsString($data['gone'], $body);
        $this->client->request('GET', '/location/'.$data['gone'].'.md');
        self::assertResponseStatusCodeSame(410);

        preg_match_all('~\]\((http://localhost[^)]*)\)~', $body, $links);
        self::assertCount(\count(array_unique($links[1])), $links[1], 'no link twice');
        // Home, listing, the price page, sitemap, the three legal pages (#81: AGB), `/ratgeber` and `/ueber-uns` (#80), `/profi-empfehlungen` (#22); the region pages Zürich (11), Zürichsee (Stäfa's 5 and the
        // city venue) and Rapperswil (Stäfa's 5), the castle page (Bern's one venue is unpublished) and `am-see` (the same 6, whose
        // `setting.lake` the lake rule adds, #68); 11 venues.
        self::assertCount(26, $links[1], implode("\n", $links[1]));
        foreach ($links[1] as $link) {
            $this->client->request('GET', $link);
            self::assertSame(200, $this->client->getResponse()->getStatusCode(), $link);
        }
    }

    public function test_the_venue_list_is_sorted_by_name(): void
    {
        $this->seedPublicRoutes();

        preg_match_all('~^- \[(.+)\]\(http://localhost/location/~m', $this->llmsTxt(), $names);
        $sorted = $names[1];
        $collator = new \Collator('de');
        usort($sorted, static fn (string $a, string $b): int => (int) $collator->compare($a, $b));

        self::assertCount(11, $names[1]);
        self::assertSame($sorted, $names[1]);
    }

    public function test_the_links_take_the_scheme_of_the_request(): void
    {
        $this->seedPublicRoutes();
        $this->client->setServerParameter('HTTPS', 'on');

        $body = $this->llmsTxt();

        self::assertStringNotContainsString('http://', $body);
        self::assertStringContainsString('](https://localhost/location/'.DetailVenues::FULL_SLUG.'.md)', $body);
    }

    private function llmsTxt(): string
    {
        $this->client->request('GET', '/llms.txt');
        self::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }
}
