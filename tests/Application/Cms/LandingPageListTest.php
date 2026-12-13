<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Geo\ValueObject\Canton;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Search\LandingFixtures;
use App\Venues\Command\AssignVenueRegions;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The landing list of #76: the 52 seeded pages with their venue counts and whether search
 * engines may index them, and the login for anyone else.
 */
final class LandingPageListTest extends WebTestCase
{
    use AdminSession;
    use Factories;
    use LandingFixtures;

    public function test_anonymous_is_sent_to_the_login(): void
    {
        $this->client->request('GET', '/admin/landingpages');

        self::assertResponseRedirects('/admin/login');
    }

    public function test_the_list_shows_every_page_with_count_and_indexing(): void
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        foreach ($this->inCanton(Canton::ZH, 3) as $venue) {
            $bus->dispatch(new AssignVenueRegions($venue->number()));
        }
        $this->connection->executeStatement("UPDATE landing_pages SET indexable = false WHERE slug = 'bern'");
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->request('GET', '/admin/landingpages');

        self::assertResponseIsSuccessful();
        self::assertSame('Landingpages 52', $crawler->filter('h1')->text());
        $rows = $this->rows($crawler);
        self::assertCount(52, $rows);
        self::assertSame(['Region', 'zuerich', 'Zürich', '3', 'indexierbar'], $rows['zuerich']);
        self::assertSame(['Region', 'bern', 'Bern', '0', 'noindex'], $rows['bern']);
        self::assertSame(['Kombination', 'zuerich/hochzeitssaal', 'Hochzeitssaal Zürich', '0', 'noindex'], $rows['zuerich/hochzeitssaal']);
        self::assertSame('Region', array_values($rows)[0][0]);
        self::assertSame('zuerich/hochzeitssaal', array_key_last($rows));

        self::assertSame('Die Seite ist auf «nicht indexieren» gesetzt.', $this->reason($crawler, 'bern'));
        self::assertSame('Weniger als 3 Locations: Suchmaschinen sehen die Seite erst ab 3.', $this->reason($crawler, 'zuerich/hochzeitssaal'));
        $id = $this->connection->fetchOne("SELECT id FROM landing_pages WHERE slug = 'zuerich'");
        self::assertIsString($id);
        self::assertSame('/admin/landingpages/'.$id, $crawler->filter('#landing-list a')->reduce(static fn (Crawler $link): bool => 'zuerich' === $link->text())->attr('href'));
    }

    public function test_the_sidebar_names_the_list(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->request('GET', '/admin/landingpages');

        self::assertSame('Landingpages', $crawler->filter('.sidebar [aria-current="page"] .sidebar__label')->text());
    }

    /**
     * @return array<string, list<string>> slug → the cells but the last change
     */
    private function rows(Crawler $crawler): array
    {
        $rows = [];
        foreach ($crawler->filter('#landing-list tbody tr')->each(static fn (Crawler $row): array => $row->filter('td')->each(static fn (Crawler $cell): string => $cell->text())) as $cells) {
            $rows[$cells[1]] = \array_slice($cells, 0, 5);
        }

        return $rows;
    }

    private function reason(Crawler $crawler, string $slug): ?string
    {
        return $crawler->filter('#landing-list tbody tr')
            ->reduce(static fn (Crawler $row): bool => $slug === $row->filter('td')->eq(1)->text())
            ->filter('[title]')
            ->attr('title');
    }
}
