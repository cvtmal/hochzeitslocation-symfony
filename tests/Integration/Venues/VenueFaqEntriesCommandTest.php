<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Command\ChangeVenueFaqEntries;
use App\Venues\Command\DeleteVenue;
use App\Venues\Entity\Venue;
use App\Venues\Exception\StaleEdit;
use App\Venues\ValueObject\VenueStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Zenstruck\Foundry\Test\Factories;

/**
 * «Häufige Fragen» (#83) through command.bus against app_test in a rolled-back transaction, as the lists of #70:
 * a whole list replaces the stored one at positions 1…n, an unchanged list keeps its rows, the cap, the row rule,
 * the stale token, the audit row and the cascade of a deleted venue.
 */
final class VenueFaqEntriesCommandTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    public function test_entries_saved_reordered_and_shortened_keep_positions_one_to_n(): void
    {
        $venue = VenueFactory::createOne();

        $this->save($venue, [self::entry('Parkplätze?'), self::entry('Hunde?'), self::entry('Feuerwerk?')]);
        self::assertSame([[1, 'Parkplätze?'], [2, 'Hunde?'], [3, 'Feuerwerk?']], $this->rows($venue));

        $this->save($venue, [self::entry('Feuerwerk?'), self::entry('Parkplätze?')]);
        self::assertSame([[1, 'Feuerwerk?'], [2, 'Parkplätze?']], $this->rows($venue));

        self::assertSame([$venue->number(), $venue->number()], $this->purger()->venues);
        self::assertSame(0, $this->purger()->listings);
    }

    public function test_texts_are_trimmed_and_stored_with_one_audit_row(): void
    {
        $venue = VenueFactory::createOne();

        $this->save($venue, [['question' => '  Gibt es Parkplätze?  ', 'answer' => "Ja.\r\nVor dem Haus.  "]]);

        self::assertSame(
            [['position' => 1, 'question' => 'Gibt es Parkplätze?', 'answer' => "Ja.\nVor dem Haus."]],
            $this->connection->fetchAllAssociative('SELECT position, question, answer FROM venue_faq_entries WHERE venue_id = ?', [$venue->id()]),
        );
        self::assertEquals(
            [['command' => ChangeVenueFaqEntries::class, 'changes' => ['changed' => ['rows']]]],
            $this->auditRows($venue->number()),
        );
    }

    public function test_an_unchanged_list_writes_no_row(): void
    {
        $venue = VenueFactory::createOne();
        $entries = [self::entry('Parkplätze?'), self::entry('Hunde?')];
        $this->save($venue, $entries);
        $ids = $this->ids($venue);

        $this->save($venue, $entries);

        self::assertSame($ids, $this->ids($venue));
    }

    public function test_an_empty_list_removes_every_entry(): void
    {
        $venue = VenueFactory::createOne();
        $this->save($venue, [self::entry('Parkplätze?')]);

        $this->save($venue, []);

        self::assertSame([], $this->rows($venue));
    }

    public function test_twenty_one_entries_are_refused(): void
    {
        $venue = VenueFactory::createOne();
        $entries = array_map(static fn (int $n): array => self::entry('Frage '.$n.'?'), range(1, 21));

        $violation = $this->violation(new ChangeVenueFaqEntries($venue->number(), $this->token($venue), ['rows'], $entries));

        self::assertSame('venue.error.too_many_faq_entries', $violation->translationKey());
        self::assertSame('entries', $violation->field);
        self::assertSame([], $this->rows($venue));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function incompleteEntries(): iterable
    {
        yield 'blank question' => ['  ', 'Ja.'];
        yield 'blank answer' => ['Parkplätze?', "\n"];
        yield 'question above 200' => [str_repeat('f', 201), 'Ja.'];
        yield 'answer above 1000' => ['Parkplätze?', str_repeat('a', 1001)];
    }

    #[DataProvider('incompleteEntries')]
    public function test_an_incomplete_entry_is_refused(string $question, string $answer): void
    {
        $venue = VenueFactory::createOne();

        $violation = $this->violation(new ChangeVenueFaqEntries($venue->number(), $this->token($venue), ['rows'], [['question' => $question, 'answer' => $answer]]));

        self::assertSame('venue.error.faq_entry_incomplete', $violation->translationKey());
        self::assertSame('entries', $violation->field);
        self::assertSame([], $this->rows($venue));
    }

    public function test_a_stale_token_is_refused(): void
    {
        $venue = VenueFactory::createOne();
        $token = $this->token($venue);
        $this->ageVenue($venue);

        try {
            $this->dispatch(new ChangeVenueFaqEntries($venue->number(), $token, ['rows'], [self::entry('Parkplätze?')]));
            self::fail('A stale token should be refused.');
        } catch (HandlerFailedException $failure) {
            self::assertCount(1, $failure->getWrappedExceptions(StaleEdit::class));
        }
        self::assertSame([], $this->rows($venue));
    }

    public function test_deleting_the_venue_deletes_its_entries(): void
    {
        $venue = VenueFactory::createOne(['status' => VenueStatus::Unpublished]);
        $this->save($venue, [self::entry('Parkplätze?')]);
        $this->em->clear();

        $this->dispatch(new DeleteVenue($venue->number(), $venue->name()));

        self::assertSame([], $this->rows($venue));
    }

    /**
     * @return array{question: string, answer: string}
     */
    private static function entry(string $question): array
    {
        return ['question' => $question, 'answer' => 'Ja, gerne.'];
    }

    /**
     * @param list<array{question: string, answer: string}> $entries
     */
    private function save(Venue $venue, array $entries): void
    {
        $this->em->clear();
        $this->dispatch(new ChangeVenueFaqEntries($venue->number(), $this->token($venue), ['rows'], $entries));
    }

    /**
     * @return list<array{int, string}> position, question
     */
    private function rows(Venue $venue): array
    {
        return array_map(
            static fn (array $row): array => [(int) $row['position'], (string) $row['question']],
            $this->connection->fetchAllAssociative('SELECT position, question FROM venue_faq_entries WHERE venue_id = ? ORDER BY position', [$venue->id()]),
        );
    }

    /**
     * @return list<mixed>
     */
    private function ids(Venue $venue): array
    {
        return $this->connection->fetchFirstColumn('SELECT id FROM venue_faq_entries WHERE venue_id = ? ORDER BY position', [$venue->id()]);
    }
}
