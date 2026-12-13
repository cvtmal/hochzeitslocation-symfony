<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;

/**
 * `faq_entries` through app:venues:import (ImportVenueContentHandler → FaqEntrySet): positions 1…n in the
 * folder's order, texts trimmed and CRLF stored as LF; a second run (also forced) keeps the rows; an update
 * replaces the list whole and a folder without the key clears it; a blank answer fails the venue.
 */
final class ImportFaqEntriesTest extends KernelTestCase
{
    use RunsContentImport;

    public function test_an_import_stores_the_entries_and_a_second_run_keeps_them(): void
    {
        $this->content->venue('schloss-fragen', ['faq_entries' => [
            ['question' => ' Dürfen Hunde mit? ', 'answer' => "Ja, an der Leine.\r\nIm Saal nicht."],
            ['question' => 'Gibt es Parkplätze?', 'answer' => '40 vor dem Haus.'],
        ]]);

        $this->assertImports();

        self::assertSame(
            [[1, 'Dürfen Hunde mit?', "Ja, an der Leine.\nIm Saal nicht."], [2, 'Gibt es Parkplätze?', '40 vor dem Haus.']],
            $this->entries('schloss-fragen'),
        );
        $ids = $this->ids('schloss-fragen');

        $this->assertImports();
        self::assertStringContainsString('Venues: 1 seen, 0 created, 0 updated, 1 unchanged', $this->display());

        $this->assertImports(['--force' => true]);
        self::assertSame($ids, $this->ids('schloss-fragen'), 'the same list writes nothing');
    }

    public function test_an_update_replaces_the_list_and_a_folder_without_it_clears_it(): void
    {
        $this->content->venue('schloss-fragen', ['faq_entries' => [
            ['question' => 'Dürfen Hunde mit?', 'answer' => 'Ja.'],
            ['question' => 'Gibt es Parkplätze?', 'answer' => '40 vor dem Haus.'],
        ]]);
        $this->assertImports();

        $this->content->change('schloss-fragen', ['faq_entries' => [['question' => 'Gibt es Parkplätze?', 'answer' => '40 vor dem Haus.']]]);
        $this->assertImports();
        self::assertSame([[1, 'Gibt es Parkplätze?', '40 vor dem Haus.']], $this->entries('schloss-fragen'));

        $this->content->change('schloss-fragen', ['faq_entries' => null]);
        $this->assertImports();
        self::assertSame([], $this->entries('schloss-fragen'));
    }

    public function test_a_blank_answer_fails_the_venue(): void
    {
        $this->content->venue('schloss-fragen', ['faq_entries' => [['question' => 'Dürfen Hunde mit?', 'answer' => '   ']]]);

        self::assertSame(Command::FAILURE, $this->import());
        self::assertStringContainsString('schloss-fragen: /faq_entries/0/answer: must not be blank', $this->display());
        self::assertFalse($this->venueRow('schloss-fragen'));
    }

    /**
     * @param array<string, mixed> $options
     */
    private function assertImports(array $options = []): void
    {
        self::assertSame(Command::SUCCESS, $this->import($options), $this->display());
    }

    /**
     * @return list<list<mixed>>
     */
    private function entries(string $key): array
    {
        return array_map(array_values(...), $this->connection->fetchAllAssociative(
            'SELECT position, question, answer FROM venue_faq_entries WHERE venue_id = ? ORDER BY position',
            [$this->venueId($key)],
        ));
    }

    /**
     * @return list<mixed>
     */
    private function ids(string $key): array
    {
        return $this->connection->fetchFirstColumn('SELECT id FROM venue_faq_entries WHERE venue_id = ? ORDER BY position', [$this->venueId($key)]);
    }
}
