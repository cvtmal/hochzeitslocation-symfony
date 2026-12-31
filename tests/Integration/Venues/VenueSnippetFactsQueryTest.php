<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueTermFactory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use App\Venues\ReadModel\VenueSnippetFacts;
use App\Venues\ReadModel\VenueSnippetFactsQuery;
use App\Venues\ValueObject\TermGroup;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The facts of the built meta description (#89). The minimal venue stands in Bern, the full one in Zürich.
 */
final class VenueSnippetFactsQueryTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;

    private EntityManagerInterface $em;
    private Connection $connection;
    private VenueSnippetFactsQuery $query;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
        $this->query = new VenueSnippetFactsQuery($this->connection);
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_a_venue_without_terms_and_regions_has_no_fact(): void
    {
        self::assertEquals(new VenueSnippetFacts(false, false, false, false), $this->query->for(DetailVenues::minimal()->id()));
    }

    /**
     * @return iterable<string, array{TermGroup, string, VenueSnippetFacts}>
     */
    public static function terms(): iterable
    {
        yield 'free ceremony indoors' => [TermGroup::Ceremony, 'free_ceremony', new VenueSnippetFacts(true, false, false, false)];
        yield 'free ceremony outdoors' => [TermGroup::Ceremony, 'free_ceremony_outdoor', new VenueSnippetFacts(true, true, false, false)];
        yield 'outdoor dining' => [TermGroup::Amenity, 'outdoor_dining', new VenueSnippetFacts(false, true, false, false)];
        yield 'overnight' => [TermGroup::Amenity, 'overnight', new VenueSnippetFacts(false, false, true, false)];
        yield 'garden' => [TermGroup::Surroundings, 'garden', new VenueSnippetFacts(false, false, false, true)];
    }

    #[DataProvider('terms')]
    public function test_a_term_sets_its_facts(TermGroup $group, string $code, VenueSnippetFacts $expected): void
    {
        $venue = DetailVenues::minimal();
        VenueTermFactory::new()->term($group, $code)->create(['venue' => $venue]);

        self::assertEquals($expected, $this->query->for($venue->id()));
    }

    public function test_rooms_on_site_count_as_overnight_without_the_term(): void
    {
        $venue = DetailVenues::minimal();
        $venue->changeOvernightRooms(12);
        $this->em->flush();

        self::assertTrue($this->query->for($venue->id())->overnight);
    }

    public function test_a_stated_region_counts(): void
    {
        $venue = DetailVenues::minimal();
        $this->region($venue, 'emmental', 'stated');

        $this->assertRegion('emmental', 'Emmental', false, $venue);
    }

    public function test_a_region_matched_by_canton_or_circle_only_does_not_count(): void
    {
        $venue = DetailVenues::minimal();
        $this->region($venue, 'vierwaldstaettersee', 'rule');

        $this->assertRegion(null, null, false, $venue);
    }

    public function test_a_region_that_lists_the_town_counts(): void
    {
        $venue = DetailVenues::full($this->em);
        $this->region($venue, 'zuerichsee', 'rule');

        $this->assertRegion('zuerichsee', 'Zürichsee', true, $venue);
    }

    public function test_a_lake_wins_over_the_primary_region(): void
    {
        $venue = DetailVenues::minimal();
        $this->region($venue, 'emmental', 'stated', primary: true);
        $this->region($venue, 'murtensee', 'stated');

        $this->assertRegion('murtensee', 'Murtensee', true, $venue);
    }

    public function test_a_region_that_cannot_be_stated_does_not_count(): void
    {
        $venue = DetailVenues::minimal();
        $this->region($venue, 'bern', 'stated');

        $this->assertRegion(null, null, false, $venue);
    }

    private function region(Venue $venue, string $slug, string $source, bool $primary = false): void
    {
        $rows = $this->connection->executeStatement(
            'INSERT INTO venue_regions (venue_id, region_id, source, is_primary) SELECT :venue, id, :source, :primary FROM regions WHERE slug = :slug',
            ['venue' => $venue->id(), 'source' => $source, 'primary' => $primary ? 'true' : 'false', 'slug' => $slug],
        );
        self::assertSame(1, $rows);
    }

    private function assertRegion(?string $slug, ?string $name, bool $isLake, Venue $venue): void
    {
        $facts = $this->query->for($venue->id());

        self::assertSame([$slug, $name, $isLake], [$facts->regionSlug, $facts->regionName, $facts->regionIsLake]);
    }
}
