<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenueTranslationFactory;
use App\Search\ReadModel\HomeRow;
use App\Search\ReadModel\HomeRowsQuery;
use App\Search\ReadModel\KnownTermsQuery;
use App\Search\ReadModel\ListingCard;
use App\Search\ReadModel\ListingQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\Bundle\DoctrineBundle\Middleware\BacktraceDebugDataHolder;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\InputBag;
use Zenstruck\Foundry\Test\Factories;

/**
 * The home page's rows against the seeded landing pages, in a rolled-back transaction.
 */
final class HomeRowsQueryTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;

    private Connection $connection;
    private HomeRowsQuery $query;

    protected function setUp(): void
    {
        self::mockTime('2026-12-27 12:00:00 Europe/Zurich');
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
        $query = self::getContainer()->get(HomeRowsQuery::class);
        self::assertInstanceOf(HomeRowsQuery::class, $query);
        $this->query = $query;
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_rows_come_in_slug_order_with_the_pages_name_and_the_head_of_its_selection(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->castle('Schloss '.$i);
        }
        $this->castle('Schloss Premium', Package::Premium);
        $this->inRegion($this->castle('Schloss Bern'), 'bern');

        $rows = $this->query->rows(['schloss', 'bern'], 3, 'de');

        self::assertSame([['schloss', 'Schloss & Burg'], ['bern', 'Bern']], array_map(static fn (HomeRow $row): array => [$row->page->slug, $row->page->name], $rows));
        self::assertCount(3, $rows[0]->cards);
        self::assertSame('Schloss Premium', $rows[0]->cards[0]->name);
        self::assertSame(['Schloss Bern'], $this->names($rows[1]->cards));

        $listing = self::getContainer()->get(ListingQuery::class);
        self::assertInstanceOf(ListingQuery::class, $listing);
        /** @var InputBag<string> $castles */
        $castles = new InputBag(['kind' => ['castle']]);
        $known = self::getContainer()->get(KnownTermsQuery::class);
        self::assertInstanceOf(KnownTermsQuery::class, $known);
        self::assertSame(
            $this->names($listing->top(SearchCriteria::fromQuery($castles, $known->all()), 3, 'de')->cards),
            $this->names($rows[0]->cards),
        );
    }

    public function test_a_row_carries_the_h1_staff_wrote_for_its_page(): void
    {
        $this->castle('Schloss');
        $this->connection->executeStatement("UPDATE landing_pages SET h1 = 'Hochzeit im Schloss' WHERE slug = 'schloss'");

        self::assertSame('Hochzeit im Schloss', $this->query->rows(['schloss'], 8, 'de')[0]->page->h1);
    }

    public function test_a_venue_in_two_rows_has_its_one_photo_in_both(): void
    {
        $venue = $this->castle('Schloss Bern', Package::Premium);
        $this->inRegion($venue, 'bern');
        VenuePhotoFactory::createOne(['venue' => $venue, 'position' => 1]);
        VenuePhotoFactory::createOne(['venue' => $venue, 'position' => 2]);

        $rows = $this->query->rows(['bern', 'schloss'], 8, 'de');

        self::assertCount(2, $rows);
        foreach ($rows as $row) {
            self::assertCount(1, $row->cards);
            self::assertCount(1, $row->cards[0]->photos);
            self::assertSame(1, $row->cards[0]->photos[0]->position);
        }
    }

    public function test_a_page_without_a_published_venue_and_an_unknown_page_have_no_row(): void
    {
        $this->castle('Schloss Entwurf', status: VenueStatus::Unpublished);
        $this->inRegion($this->castle('Schloss Bern'), 'bern');

        $rows = $this->query->rows(['gibt-es-nicht', 'luzern', 'bern'], 8, 'de');

        self::assertSame(['bern'], array_map(static fn (HomeRow $row): string => $row->page->slug, $rows));
        self::assertSame([], $this->query->rows([], 8, 'de'));
    }

    public function test_a_page_whose_stored_query_lost_every_value_has_no_row(): void
    {
        $this->castle('Schloss');
        $this->connection->executeStatement("UPDATE landing_pages SET criteria = '{\"kind\":[\"gibt_es_nicht\"]}' WHERE slug = 'schloss'");

        self::assertSame([], $this->query->rows(['schloss'], 8, 'de'));
    }

    public function test_it_takes_one_query_per_row_and_three_for_pages_terms_and_photos(): void
    {
        $this->inRegion($this->castle('Schloss Bern'), 'bern');
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(BacktraceDebugDataHolder::class, $holder);

        $holder->reset();
        self::assertCount(2, $this->query->rows(['bern', 'schloss', 'luzern'], 8, 'de'));

        self::assertCount(6, $holder->getData()['default'] ?? []);
    }

    private function castle(string $name, Package $package = Package::Free, VenueStatus $status = VenueStatus::Published): Venue
    {
        $venue = VenueFactory::new()
            ->package($package)
            ->afterInstantiate(static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Castle))
            ->create(['name' => $name, 'status' => $status]);
        VenueTranslationFactory::createOne(['venue' => $venue]);

        return $venue;
    }

    /** The row a rule would give, written by SQL: a factory venue has none. */
    private function inRegion(Venue $venue, string $slug): void
    {
        self::assertSame(1, $this->connection->executeStatement(
            "INSERT INTO venue_regions (venue_id, region_id, source, is_primary) SELECT :venue, id, 'rule', TRUE FROM regions WHERE slug = :slug",
            ['venue' => $venue->id(), 'slug' => $slug],
        ));
    }

    /**
     * @param list<ListingCard> $cards
     *
     * @return list<string>
     */
    private function names(array $cards): array
    {
        return array_map(static fn (ListingCard $card): string => $card->name, $cards);
    }
}
