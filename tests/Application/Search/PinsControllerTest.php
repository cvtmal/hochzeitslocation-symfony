<?php

declare(strict_types=1);

namespace App\Tests\Application\Search;

use App\Factory\VenueFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\Entity\Town;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Venues\Command\AssignVenueRegions;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

use function Zenstruck\Foundry\Persistence\repository;

/**
 * The pins of a region page's map (GH-98). The client shares the test's connection (no reboot), so the venues created
 * here are visible to the request and rolled back afterwards.
 */
final class PinsControllerTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;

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

        $this->venue('Zürich', 'Seesaal', 47.3769, 8.5417);
        $this->venue('Bern', 'Aaresaal', 46.948, 7.4474);
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_a_region_gives_its_own_pins(): void
    {
        $pins = $this->fetchPins('/_search/pins?region=zuerich');

        self::assertCount(1, $pins);
        self::assertSame(47.3769, $pins[0]['a']);
        self::assertSame(8.5417, $pins[0]['o']);
        self::assertSame(['Seesaal'], array_column($pins[0]['v'], 'n'));
        self::assertStringStartsWith('/location/', $pins[0]['v'][0]['u']);
        self::assertSame('Zürich', $pins[0]['v'][0]['p']);
        self::assertSame('noindex', $this->client->getResponse()->headers->get('X-Robots-Tag'));
    }

    public function test_an_invalid_value_is_ignored_and_an_unknown_region_is_empty(): void
    {
        self::assertCount(2, $this->fetchPins('/_search/pins'));
        self::assertCount(2, $this->fetchPins('/_search/pins?guests=abc&nonsense[]=1'));
        self::assertSame([], $this->fetchPins('/_search/pins?region=gibt-es-nicht'));
    }

    /**
     * @return list<array{a: float, o: float, t: string, v: list<array{n: string, u: string, p: string}>}>
     */
    private function fetchPins(string $url): array
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');

        /** @var list<array{a: float, o: float, t: string, v: list<array{n: string, u: string, p: string}>}> $pins */
        $pins = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $pins;
    }

    private function venue(string $townName, string $name, float $lat, float $lng): void
    {
        $town = repository(Town::class)->findOneBy(['name' => $townName]);
        self::assertInstanceOf(Town::class, $town);
        $venue = VenueFactory::createOne(['name' => $name, 'town' => $town, 'lat' => $lat, 'lng' => $lng]);
        VenueTranslationFactory::createOne(['venue' => $venue]);
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new AssignVenueRegions($venue->number()));
    }
}
