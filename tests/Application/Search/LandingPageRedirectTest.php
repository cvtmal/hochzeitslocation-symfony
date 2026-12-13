<?php

declare(strict_types=1);

namespace App\Tests\Application\Search;

use App\Cms\Command\SaveLandingPage;
use App\Shared\ValueObject\LandingPageType;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * A renamed landing page keeps its old address as a 301 (#76): SaveLandingPage writes the old
 * slug into `landing_page_slug_history`, the public route answers it with a redirect to the
 * current address, cached like every other 301 (S10). The client shares the test's connection
 * (no reboot), so the rename is visible to the request and rolled back.
 */
final class LandingPageRedirectTest extends WebTestCase
{
    private const string PAGE_CACHE = 'public, s-maxage=86400, stale-if-error=86400, stale-while-revalidate=86400';

    private KernelBrowser $client;
    private Connection $connection;

    protected function setUp(): void
    {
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

    public function test_the_old_slug_of_a_renamed_page_is_a_301_to_its_new_address(): void
    {
        $this->dispatch(new SaveLandingPage($this->pageId('zuerich'), 'stadt-zuerich', 'Zürich', LandingPageType::Region, 'zuerich', [], null, 'hochzeitslocation zürich', true, null, null, null, null, [], []));

        $this->client->request('GET', '/zuerich');
        self::assertResponseRedirects('/stadt-zuerich', 301);
        self::assertSame(self::PAGE_CACHE, $this->client->getResponse()->headers->get('Cache-Control'));

        $this->client->request('GET', '/stadt-zuerich');
        self::assertResponseIsSuccessful();
    }

    public function test_a_renamed_combination_redirects_on_the_two_segment_route(): void
    {
        $this->dispatch(new SaveLandingPage($this->pageId('zuerich/hochzeitssaal'), 'stadt-zuerich/hochzeitssaal', 'Hochzeitssaal Zürich', LandingPageType::Combo, 'zuerich', ['kind' => ['hall'], 'capacity_min' => '80'], 'zuerich', 'hochzeitssaal zürich', true, null, null, null, null, [], []));

        $this->client->request('GET', '/zuerich/hochzeitssaal');
        self::assertResponseRedirects('/stadt-zuerich/hochzeitssaal', 301);
        self::assertSame('listing_landing_combo', $this->client->getRequest()->attributes->get('_route'));

        $this->client->request('GET', '/stadt-zuerich/hochzeitssaal');
        self::assertResponseIsSuccessful();
    }

    public function test_an_unknown_slug_is_still_a_404(): void
    {
        foreach (['/gibt-es-nicht', '/gibt-es-nicht/hochzeitssaal'] as $uri) {
            $this->client->request('GET', $uri);
            self::assertResponseStatusCodeSame(404, $uri);
            self::assertSame('no-cache, private', $this->client->getResponse()->headers->get('Cache-Control'), $uri);
        }
    }

    private function dispatch(SaveLandingPage $command): void
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch($command);
    }

    private function pageId(string $slug): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM landing_pages WHERE slug = :slug', ['slug' => $slug]);
        self::assertIsString($id);

        return $id;
    }
}
