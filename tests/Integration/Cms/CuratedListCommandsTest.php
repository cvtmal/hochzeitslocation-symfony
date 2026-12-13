<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\Command\AddCuratedListEntry;
use App\Cms\Command\RemoveCuratedListEntry;
use App\Cms\Command\ReorderCuratedList;
use App\Cms\Command\SaveCuratedListEntry;
use App\Cms\Exception\ContentTooLong;
use App\Cms\Exception\CuratedListEntryNotFound;
use App\Cms\Exception\CuratedListEntryStale;
use App\Cms\Exception\CuratedListStale;
use App\Cms\Exception\CuratedVenueNotFound;
use App\Cms\Exception\VenueAlreadyCurated;
use App\Factory\VenueFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use App\Venues\Entity\Venue;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * The four commands of the curated list (#81) on the bus: add, save, remove, reorder, their
 * refusals, the audit rows and the purge.
 */
final class CuratedListCommandsTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;

    public function test_added_entries_go_to_the_end_trimmed(): void
    {
        [$a, $b, $c] = $this->threeEntries();

        self::assertSame([
            [$a, 1, 'Text A'],
            [$b, 2, 'Text B'],
            [$c, 3, 'Text C'],
        ], $this->list());
    }

    public function test_a_venue_is_added_once(): void
    {
        $venue = $this->venue();
        $this->add($venue, 'Erster Text');

        $refusal = $this->refusal(new AddCuratedListEntry($venue->id(), 'Zweiter Text'), VenueAlreadyCurated::class);

        self::assertSame(VenueAlreadyCurated::forVenue($venue->number())->getMessage(), $refusal->getMessage());
        self::assertCount(1, $this->list());
    }

    public function test_an_unknown_venue_is_refused(): void
    {
        $this->refusal(new AddCuratedListEntry('0193a0d4-0000-7000-8000-000000000000', 'Text'), CuratedVenueNotFound::class);
        $this->refusal(new AddCuratedListEntry('keine-uuid', 'Text'), CuratedVenueNotFound::class);

        self::assertSame([], $this->list());
    }

    public function test_a_text_over_the_limit_is_refused(): void
    {
        $this->refusal(new AddCuratedListEntry($this->venue()->id(), str_repeat('ä', 2001)), ContentTooLong::class);
        $this->add($this->venue(), str_repeat('ä', 2000).' ');

        self::assertSame(2000, mb_strlen($this->list()[0][2]));
    }

    public function test_a_stale_token_is_refused(): void
    {
        $id = $this->add($this->venue(), 'Alter Text');
        $token = $this->token($id);
        // Reloaded, or the in-memory microseconds could round to the token minus one.
        $this->em->clear();

        $refusal = $this->refusal(new SaveCuratedListEntry($id, 'Neuer Text', (string) ((int) $token - 1)), CuratedListEntryStale::class);

        self::assertSame(CuratedListEntryStale::forId($id)->getMessage(), $refusal->getMessage());
        self::assertSame('Alter Text', $this->list()[0][2]);
    }

    public function test_a_fresh_token_stores_the_trimmed_text(): void
    {
        $id = $this->add($this->venue(), 'Alter Text');
        $token = $this->token($id);
        // updated_at is TIMESTAMP(0): reload, so the entity holds the stored, rounded value.
        $this->em->clear();

        $this->answer(new SaveCuratedListEntry($id, "  Neuer Text\n", $token));

        self::assertSame('Neuer Text', $this->list()[0][2]);
    }

    public function test_an_unknown_entry_is_refused(): void
    {
        $this->refusal(new SaveCuratedListEntry('0193a0d4-0000-7000-8000-000000000000', 'Text'), CuratedListEntryNotFound::class);
        $this->refusal(new RemoveCuratedListEntry('keine-uuid'), CuratedListEntryNotFound::class);
    }

    public function test_a_reorder_is_stored(): void
    {
        [$a, $b, $c] = $this->threeEntries();

        $this->answer(new ReorderCuratedList([$c, $a, $b]));

        self::assertSame([[$c, 1], [$a, 2], [$b, 3]], $this->order());
    }

    public function test_a_reorder_with_another_set_of_ids_is_refused(): void
    {
        [$a, $b, $c] = $this->threeEntries();

        $this->refusal(new ReorderCuratedList([$c, $a]), CuratedListStale::class);
        $this->refusal(new ReorderCuratedList([$c, $a, $b, $b]), CuratedListStale::class);
        $this->refusal(new ReorderCuratedList([$c, $a, $a]), CuratedListStale::class);

        self::assertSame([[$a, 1], [$b, 2], [$c, 3]], $this->order());
    }

    public function test_a_removal_leaves_a_gap_that_the_next_reorder_closes(): void
    {
        [$a, $b, $c] = $this->threeEntries();

        $this->answer(new RemoveCuratedListEntry($b));
        self::assertSame([[$a, 1], [$c, 3]], $this->order());

        $this->answer(new ReorderCuratedList([$a, $c]));
        self::assertSame([[$a, 1], [$c, 2]], $this->order());

        $d = $this->add($this->venue(), 'Text D');
        self::assertSame([[$a, 1], [$c, 2], [$d, 3]], $this->order());
    }

    public function test_each_change_purges_the_listings_once_and_a_refusal_or_no_change_never(): void
    {
        $purges = $this->purger()->listings;
        $venue = $this->venue();
        $id = $this->add($venue, 'Text');
        $second = $this->add($this->venue(), 'Text');
        self::assertSame($purges + 2, $this->purger()->listings);

        // A refusal and a reorder into the order the list has purge nothing.
        $this->refusal(new AddCuratedListEntry($venue->id(), 'Text'), VenueAlreadyCurated::class);
        $this->answer(new ReorderCuratedList([$id, $second]));
        $this->answer(new SaveCuratedListEntry($id, 'Neuer Text'));
        self::assertSame($purges + 3, $this->purger()->listings);

        $this->answer(new ReorderCuratedList([$second, $id]));
        $this->answer(new RemoveCuratedListEntry($id));
        self::assertSame($purges + 5, $this->purger()->listings);
    }

    public function test_each_command_leaves_an_audit_row_without_the_text(): void
    {
        $venue = $this->venue();
        $id = $this->add($venue, 'Ein geheimer Text');
        $other = $this->add($this->venue(), 'Ein geheimer Text');
        $this->answer(new SaveCuratedListEntry($id, 'Ein geheimer neuer Text'));
        $this->answer(new ReorderCuratedList([$other, $id]));
        $this->answer(new RemoveCuratedListEntry($id));

        $rows = $this->connection->fetchAllAssociative("SELECT command, subject_type, subject_id, changes::text AS changes FROM admin_audit_log WHERE subject_type IN ('curated_list_entry', 'curated_list') ORDER BY created_at, id");
        $rows = array_map(static function (array $row): array {
            self::assertIsString($row['changes']);

            return [$row['command'], $row['subject_type'], $row['subject_id'], json_decode($row['changes'], true, flags: \JSON_THROW_ON_ERROR)];
        }, $rows);

        self::assertSame([
            [AddCuratedListEntry::class, 'curated_list_entry', $venue->id(), ['action' => 'add']],
            [AddCuratedListEntry::class, 'curated_list_entry', $rows[1][2], ['action' => 'add']],
            [SaveCuratedListEntry::class, 'curated_list_entry', $id, ['action' => 'save']],
            [ReorderCuratedList::class, 'curated_list', 'main', ['count' => 2]],
            [RemoveCuratedListEntry::class, 'curated_list_entry', $id, ['action' => 'remove']],
        ], $rows);
        self::assertStringNotContainsString('geheim', (string) $this->connection->fetchOne("SELECT string_agg(changes::text, ' ') FROM admin_audit_log"));
    }

    /**
     * @return array{string, string, string}
     */
    private function threeEntries(): array
    {
        return [
            $this->add($this->venue(), ' Text A '),
            $this->add($this->venue(), "Text B\n"),
            $this->add($this->venue(), 'Text C'),
        ];
    }

    private function venue(): Venue
    {
        return VenueFactory::new()->withoutLocation(null)->create();
    }

    private function add(Venue $venue, string $text): string
    {
        $id = $this->answer(new AddCuratedListEntry($venue->id(), $text));
        self::assertIsString($id);

        return $id;
    }

    /**
     * @return list<array{string, int, string}> id, position, text by position
     */
    private function list(): array
    {
        $this->em->flush();

        return array_map(
            static fn (array $row): array => [(string) $row['id'], (int) $row['position'], (string) $row['text']],
            $this->connection->fetchAllAssociative('SELECT id, position, text FROM curated_list_entries ORDER BY position'),
        );
    }

    /**
     * @return list<array{string, int}>
     */
    private function order(): array
    {
        return array_map(static fn (array $row): array => [$row[0], $row[1]], $this->list());
    }

    /**
     * The stale token as a reader takes it: `updated_at` in Unix seconds.
     */
    private function token(string $id): string
    {
        $token = $this->connection->fetchOne('SELECT EXTRACT(EPOCH FROM updated_at)::bigint FROM curated_list_entries WHERE id = :id', ['id' => $id]);
        self::assertIsNumeric($token);

        return (string) $token;
    }

    private function purger(): RecordingHttpCachePurger
    {
        $purger = self::getContainer()->get(RecordingHttpCachePurger::class);
        self::assertInstanceOf(RecordingHttpCachePurger::class, $purger);

        return $purger;
    }

    private function answer(object $command): mixed
    {
        return $this->bus()->dispatch($command)->last(HandledStamp::class)?->getResult();
    }

    /**
     * @template T of \Throwable
     *
     * @param class-string<T> $expected
     *
     * @return T
     */
    private function refusal(object $command, string $expected): \Throwable
    {
        try {
            $this->bus()->dispatch($command);
        } catch (HandlerFailedException $failure) {
            $refusal = $failure->getPrevious();
            self::assertInstanceOf($expected, $refusal);

            return $refusal;
        }

        self::fail('The command should have been refused.');
    }

    private function bus(): MessageBusInterface
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus;
    }
}
