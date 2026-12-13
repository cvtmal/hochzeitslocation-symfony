<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use App\Factory\VenueFactory;
use App\Factory\VenueTranslationFactory;
use App\Search\ReadModel\CuratedEntry;
use App\Search\ReadModel\CuratedListQuery;
use App\Shared\Uid\EntityId;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The public read of the curated list (#81): visible entries in staff order, the unpublished
 * venue's entry left out, and the indexability threshold of `%landing.min_venues%` (3). The rows
 * are written by SQL, as Search knows the table only by SQL; tearDown rolls them back.
 */
final class CuratedListQueryTest extends KernelTestCase
{
    use Factories;

    private Connection $connection;
    private CuratedListQuery $query;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
        $query = self::getContainer()->get(CuratedListQuery::class);
        self::assertInstanceOf(CuratedListQuery::class, $query);
        $this->query = $query;
    }

    protected function tearDown(): void
    {
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        parent::tearDown();
    }

    public function test_entries_come_in_staff_order_without_an_unpublished_venue(): void
    {
        $seeblick = $this->venue('Seeblick', VenueStatus::Published);
        $alpenhof = $this->venue('Alpenhof', VenueStatus::Published);
        $hidden = $this->venue('Versteckt', VenueStatus::Unpublished);
        $this->entry($seeblick, 3, 'Am See.');
        $this->entry($hidden, 1, 'Noch nicht online.');
        $this->entry($alpenhof, 2, 'In den Bergen.');

        self::assertEquals([
            new CuratedEntry($alpenhof->number(), 'In den Bergen.'),
            new CuratedEntry($seeblick->number(), 'Am See.'),
        ], $this->query->entries());
    }

    public function test_an_empty_list_has_no_entries_and_is_not_indexable(): void
    {
        self::assertSame([], $this->query->entries());
        self::assertFalse($this->query->isIndexable());
    }

    public function test_the_list_is_indexable_from_three_visible_entries(): void
    {
        $this->entry($this->venue('Eins', VenueStatus::Published), 1, 'Text eins.');
        $this->entry($this->venue('Zwei', VenueStatus::Published), 2, 'Text zwei.');
        $this->entry($this->venue('Unsichtbar', VenueStatus::Unpublished), 3, 'Text drei.');

        self::assertFalse($this->query->isIndexable(), 'Two visible entries are not enough.');

        $this->entry($this->venue('Vier', VenueStatus::Published), 4, 'Text vier.');

        self::assertTrue($this->query->isIndexable());
    }

    private function venue(string $name, VenueStatus $status): Venue
    {
        $venue = VenueFactory::new()->withoutLocation(null)->create(['name' => $name, 'status' => $status]);
        VenueTranslationFactory::createOne(['venue' => $venue]);

        return $venue;
    }

    private function entry(Venue $venue, int $position, string $text): void
    {
        $this->connection->insert('curated_list_entries', ['id' => EntityId::generate(), 'venue_id' => $venue->id(), 'position' => $position, 'text' => $text]);
    }
}
