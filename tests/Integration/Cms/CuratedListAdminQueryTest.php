<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\Command\AddCuratedListEntry;
use App\Cms\Command\ReorderCuratedList;
use App\Cms\ReadModel\CuratedListAdminQuery;
use App\Cms\ReadModel\CuratedListAdminRow;
use App\Factory\VenueFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * The back office's read of the curated list (#81): rows in their order with the venue's
 * status, and one entry with its stale token.
 */
final class CuratedListAdminQueryTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;

    public function test_rows_come_in_their_order_with_the_venue_and_its_status(): void
    {
        $alpenhof = $this->venue('Alpenhof', VenueStatus::Published);
        $seeblick = $this->venue('Seeblick', VenueStatus::Unpublished);
        $a = $this->add($alpenhof, 'Text A');
        $b = $this->add($seeblick, 'Text B');
        $this->bus()->dispatch(new ReorderCuratedList([$b, $a]));
        $this->em->flush();

        $rows = $this->query()->rows();

        self::assertEquals([
            new CuratedListAdminRow($b, 1, $seeblick->number(), 'Seeblick', false, 'Text B'),
            new CuratedListAdminRow($a, 2, $alpenhof->number(), 'Alpenhof', true, 'Text A'),
        ], $rows);
    }

    public function test_an_empty_list_has_no_rows(): void
    {
        self::assertSame([], $this->query()->rows());
    }

    public function test_an_entry_carries_its_stale_token(): void
    {
        $venue = $this->venue('Schloss am See', VenueStatus::Published);
        $id = $this->add($venue, 'Ein Text');
        $this->em->flush();

        $entry = $this->query()->entry($id);

        self::assertNotNull($entry);
        self::assertSame($id, $entry->id);
        self::assertSame($venue->number(), $entry->venueNumber);
        self::assertSame('Schloss am See', $entry->venueName);
        self::assertSame('Ein Text', $entry->text);
        self::assertSame(
            (string) $this->connection->fetchOne('SELECT EXTRACT(EPOCH FROM updated_at)::bigint FROM curated_list_entries WHERE id = :id', ['id' => $id]),
            $entry->loadedAt,
        );
        self::assertMatchesRegularExpression('/\A\d+\z/', $entry->loadedAt);
    }

    public function test_an_unknown_or_malformed_id_gives_no_entry(): void
    {
        self::assertNull($this->query()->entry('0193a0d4-0000-7000-8000-000000000000'));
        self::assertNull($this->query()->entry('keine-uuid'));
    }

    private function venue(string $name, VenueStatus $status): Venue
    {
        return VenueFactory::new()->withoutLocation(null)->create(['name' => $name, 'status' => $status]);
    }

    private function add(Venue $venue, string $text): string
    {
        $id = $this->bus()->dispatch(new AddCuratedListEntry($venue->id(), $text))->last(HandledStamp::class)?->getResult();
        self::assertIsString($id);

        return $id;
    }

    private function query(): CuratedListAdminQuery
    {
        return new CuratedListAdminQuery($this->connection);
    }

    private function bus(): MessageBusInterface
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus;
    }
}
