<?php

declare(strict_types=1);

namespace App\Tests\Application\Venues;

use App\Factory\VenueSlugHistoryFactory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Venues\DetailVenues;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The venue pages moved from `/hochzeitslocation/{slug}…` to `/location/{slug}…` (#64): an old GET
 * answers one 301 to the current slug on the new path, a slug from the history included, without
 * the query; an unknown slug is 404 and an unpublished venue 410, as on the new path.
 */
final class LegacyVenuePathTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;

    private const string OLD = '/hochzeitslocation/';
    private const string NEW = '/location/';
    private const string HISTORY_SLUG = 'altes-schloss-seeblick';
    private const string PAGE_CACHE = 'public, s-maxage=86400, stale-if-error=86400, stale-while-revalidate=86400';

    private KernelBrowser $client;
    private Connection $connection;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    /**
     * The telefon target sits behind the phone limiter, so only its `Location` is checked.
     *
     * @return iterable<string, array{string, bool}> path suffix, whether the target is requested
     */
    public static function oldPaths(): iterable
    {
        yield 'detail' => ['', true];
        yield 'markdown' => ['.md', true];
        yield 'telefon' => ['/telefon', false];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function suffixes(): iterable
    {
        foreach (self::oldPaths() as $name => [$suffix]) {
            yield $name => [$suffix];
        }
    }

    #[DataProvider('oldPaths')]
    public function test_the_current_slug_moves_to_the_new_path(string $suffix, bool $followed): void
    {
        DetailVenues::full($this->em);

        $this->client->request('GET', self::OLD.DetailVenues::FULL_SLUG.$suffix);

        $this->assertMovedTo(self::NEW.DetailVenues::FULL_SLUG.$suffix);
        if ($followed) {
            $this->client->followRedirect();
            self::assertResponseStatusCodeSame(200);
        }
    }

    #[DataProvider('oldPaths')]
    public function test_a_history_slug_moves_straight_to_the_current_slug_on_the_new_path(string $suffix, bool $followed): void
    {
        $venue = DetailVenues::full($this->em);
        VenueSlugHistoryFactory::createOne(['venue' => $venue, 'slug' => self::HISTORY_SLUG]);

        $this->client->request('GET', self::OLD.self::HISTORY_SLUG.$suffix);

        $this->assertMovedTo(self::NEW.DetailVenues::FULL_SLUG.$suffix);
        if ($followed) {
            // One hop: the target is the page itself, not the slug redirect of the new route.
            $this->client->followRedirect();
            self::assertResponseStatusCodeSame(200);
        }
    }

    #[DataProvider('suffixes')]
    public function test_an_unknown_slug_is_not_found(string $suffix): void
    {
        DetailVenues::full($this->em);

        $this->client->request('GET', self::OLD.'gibt-es-nicht'.$suffix);

        self::assertResponseStatusCodeSame(404);
    }

    #[DataProvider('suffixes')]
    public function test_an_unpublished_venue_is_gone(string $suffix): void
    {
        $venue = DetailVenues::full($this->em);
        VenueSlugHistoryFactory::createOne(['venue' => $venue, 'slug' => self::HISTORY_SLUG]);
        $venue->unpublish();
        $this->em->flush();

        $this->client->request('GET', self::OLD.DetailVenues::FULL_SLUG.$suffix);
        self::assertResponseStatusCodeSame(410);

        $this->client->request('GET', self::OLD.self::HISTORY_SLUG.$suffix);
        self::assertResponseStatusCodeSame(410);
    }

    #[DataProvider('suffixes')]
    public function test_the_query_is_not_carried(string $suffix): void
    {
        DetailVenues::full($this->em);

        $this->client->request('GET', self::OLD.DetailVenues::FULL_SLUG.$suffix.'?anfrage=gesendet&_hash=abc&slug=anderes');

        $this->assertMovedTo(self::NEW.DetailVenues::FULL_SLUG.$suffix);
    }

    #[DataProvider('suffixes')]
    public function test_the_redirect_is_publicly_cacheable(string $suffix): void
    {
        DetailVenues::full($this->em);

        $this->client->request('GET', self::OLD.DetailVenues::FULL_SLUG.$suffix);
        $response = $this->client->getResponse();

        self::assertSame(301, $response->getStatusCode());
        self::assertSame(self::PAGE_CACHE, $response->headers->get('Cache-Control'));
        self::assertSame([], $response->headers->getCookies());
    }

    /** The exact header, so a query or a host in it fails. */
    private function assertMovedTo(string $location): void
    {
        $response = $this->client->getResponse();

        self::assertSame(301, $response->getStatusCode());
        self::assertSame($location, $response->headers->get('Location'));
    }
}
