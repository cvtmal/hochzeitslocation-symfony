<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `app:cms:import-page-texts` (#75, R-36) on the fictional fixture and sheets built from its
 * header: only "fertig" rows are written, through the audited `SaveLandingPage`; a second run
 * changes nothing; a later delivery replaces and empties; an FAQ that cannot be split leaves the
 * page's FAQ alone; unknown URLs, duplicates, refusals and half sections are listed with exit 0.
 * Against the seeded `landing_pages` of app_test, in a rolled-back transaction.
 */
final class ImportPageTextsCommandTest extends KernelTestCase
{
    use RollsBackDatabase {
        tearDown as private rollBack;
    }

    private const string FIXTURE = __DIR__.'/../../Fixtures/Cms/toni-texte.csv';

    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        $this->rollBack();
    }

    public function test_the_fertig_row_writes_one_page(): void
    {
        $bern = $this->texts('bern');
        $audit = $this->auditCount();

        [$status, $output] = $this->import(self::FIXTURE);

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('Rows: 2. Changed: 1, unchanged: 0, not fertig: 1, unknown URL: 0, duplicate: 0, refused: 0.', $output);
        $page = $this->texts('zuerich');
        self::assertSame('Hochzeitslocation Zürich: Säle, Seen und Scheunen', $page['title']);
        self::assertStringStartsWith('Finde deine Hochzeitslocation in Zürich', (string) $page['meta_description']);
        self::assertSame('Hochzeitslocations in Zürich', $page['h1']);
        self::assertStringContainsString('[am See](/am-see)', (string) $page['intro']);
        self::assertSame(['Heiraten in der Stadt', 'Feiern am Wasser', 'Ländlich und ruhig'], array_column($page['sections'], 'heading'));
        self::assertSame("In der Altstadt feierst du mit kurzen Wegen für alle Gäste.\nViele Säle bieten Platz für 80 bis 150 Personen.", $page['sections'][0]['body']);
        // JSONB keeps object keys in its own order, so the entries are compared by key.
        self::assertEquals([
            ['question' => 'Wie früh solltest du die Location reservieren?', 'answer' => 'Für einen Samstag im Sommer etwa ein bis zwei Jahre im Voraus.'],
            ['question' => 'Gibt es Locations direkt am Wasser?', 'answer' => 'Ja, schau dir die Locations [am See](/am-see) an.'],
        ], $page['faq']);
        self::assertSame($bern, $this->texts('bern'), 'the unfinished row is not written');

        self::assertSame($audit + 1, $this->auditCount());
        self::assertSame(
            [['actor_type' => 'console', 'command' => 'App\Cms\Command\SaveLandingPage']],
            $this->connection->fetchAllAssociative("SELECT actor_type, command FROM admin_audit_log WHERE subject_type = 'landing_page' AND subject_id = 'zuerich'"),
        );
    }

    public function test_a_second_run_changes_nothing(): void
    {
        [$first] = $this->import(self::FIXTURE);
        $this->em->clear();
        $audit = $this->auditCount();
        $updatedAt = $this->updatedAt('zuerich');

        [$status, $output] = $this->import(self::FIXTURE);

        self::assertSame([Command::SUCCESS, Command::SUCCESS], [$first, $status]);
        self::assertStringContainsString('Rows: 2. Changed: 0, unchanged: 1, not fertig: 1,', $output);
        self::assertSame($audit, $this->auditCount(), 'the second run writes no audit row');
        self::assertSame($updatedAt, $this->updatedAt('zuerich'));
    }

    public function test_a_later_delivery_overwrites_and_empties(): void
    {
        $this->import(self::FIXTURE);
        $this->em->clear();

        [$status, $output] = $this->import($this->sheet([
            $this->row('fertig', '/zuerich', [10 => 'Hochzeitslocation Zürich: die zweite Lieferung', 20 => '', 21 => '', 22 => '']),
        ]));

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('Rows: 1. Changed: 1, unchanged: 0,', $output);
        $page = $this->texts('zuerich');
        self::assertSame('Hochzeitslocation Zürich: die zweite Lieferung', $page['title']);
        self::assertSame(['Erster Abschnitt', 'Zweiter Abschnitt'], array_column($page['sections'], 'heading'));
        self::assertSame([], $page['faq']);
    }

    public function test_an_empty_cell_clears_its_field(): void
    {
        $this->import(self::FIXTURE);
        $this->em->clear();

        $this->import($this->sheet([$this->row('fertig', '/zuerich', [12 => '', 15 => ''])]));

        $page = $this->texts('zuerich');
        self::assertNull($page['meta_description']);
        self::assertNull($page['intro']);
        self::assertSame('Hochzeitslocation Zürich: aus dem Test', $page['title']);
    }

    public function test_an_unsplittable_faq_is_reported_and_the_other_fields_are_written(): void
    {
        $this->import(self::FIXTURE);
        $this->em->clear();
        $faq = $this->texts('zuerich')['faq'];
        self::assertCount(2, $faq);

        [$status, $output] = $this->import($this->sheet([
            $this->row('fertig', '/zuerich', [20 => 'Nur eine Überschrift', 21 => '', 22 => 'Kein Fragezeichen hier']),
        ]));

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('Changed: 1,', $output);
        self::assertStringContainsString("FAQ not split, FAQ left as it was: 1\n  row 2: zuerich\n", $output);
        self::assertStringContainsString("Incomplete section, skipped: 1\n  row 2: section 3 has a heading without text\n", $output);
        self::assertStringNotContainsString('FAQ could not be split', $output, 'listed once, under its own heading');
        $page = $this->texts('zuerich');
        self::assertSame($faq, $page['faq']);
        self::assertSame('Hochzeitslocation Zürich: aus dem Test', $page['title']);
        self::assertSame(['Erster Abschnitt', 'Zweiter Abschnitt'], array_column($page['sections'], 'heading'));
    }

    public function test_an_unknown_url_and_a_duplicate_are_listed(): void
    {
        [$status, $output] = $this->import($this->sheet([
            $this->row('fertig', '/ratgeber/x'),
            $this->row('fertig', '/'),
            $this->row('fertig', '/zuerich/'),
            $this->row('Fertig', '/zuerich', [10 => 'Die zweite Zeile gewinnt nicht']),
        ]));

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('Rows: 4. Changed: 1, unchanged: 0, not fertig: 0, unknown URL: 2, duplicate: 1, refused: 0.', $output);
        self::assertStringContainsString("Unknown URL: 2\n  row 2: '/ratgeber/x'\n  row 3: '/'\n", $output);
        self::assertStringContainsString("Duplicate, not applied: 1\n  row 5: zuerich, already handled by row 4\n", $output);
        self::assertSame('Hochzeitslocation Zürich: aus dem Test', $this->texts('zuerich')['title']);
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $before = $this->texts('zuerich');
        $audit = $this->auditCount();

        [$status, $output] = $this->import(self::FIXTURE, dryRun: true);

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('Dry run: Rows: 2. Changed: 1, unchanged: 0, not fertig: 1, unknown URL: 0, duplicate: 0, refused: 0.', $output);
        self::assertSame($before, $this->texts('zuerich'));
        self::assertSame($audit, $this->auditCount());
    }

    public function test_a_refusal_is_listed_and_the_run_goes_on(): void
    {
        [$status, $output] = $this->import($this->sheet([
            $this->row('fertig', '/zuerich', [10 => str_repeat('a', 121)]),
            $this->row('fertig', '/bern'),
        ]));

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('Changed: 1, unchanged: 0, not fertig: 0, unknown URL: 0, duplicate: 0, refused: 1.', $output);
        self::assertMatchesRegularExpression('/Refused: 1\n  row 2: zuerich: .+\n/', $output);
        self::assertNull($this->texts('zuerich')['title']);
        self::assertSame('Hochzeitslocation Zürich: aus dem Test', $this->texts('bern')['title']);
    }

    public function test_a_file_that_is_not_the_sheet_fails(): void
    {
        $file = $this->tempFile();
        file_put_contents($file, "Location,Slug\nTest,test\n");

        [$status, $output] = $this->import($file);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('is not the «Toni Texte» sheet', $output);
    }

    /**
     * A full row with fictional texts; `$cells` (column index → text) replaces single cells.
     *
     * @param array<int, string> $cells
     *
     * @return array<int, string> the 28 cells, A first
     */
    private function row(string $status, string $url, array $cells = []): array
    {
        $row = array_fill(0, 28, '');
        $row[0] = $status;
        $row[4] = $url;
        $row[10] = 'Hochzeitslocation Zürich: aus dem Test';
        $row[12] = 'Eine erfundene Meta-Description für den Test, lang genug für die Suchmaschine und kurz genug für die Grenze.';
        $row[14] = 'Hochzeitslocations aus dem Test';
        $row[15] = 'Eine Einleitung mit einem Link [am See](/am-see).';
        $row[16] = 'Erster Abschnitt';
        $row[17] = 'Text eins.';
        $row[18] = 'Zweiter Abschnitt';
        $row[19] = 'Text zwei.';
        $row[20] = 'Dritter Abschnitt';
        $row[21] = 'Text drei.';
        $row[22] = "Ist das ein Test?\nJa, erfunden.";
        foreach ($cells as $index => $text) {
            $row[$index] = $text;
        }

        return $row;
    }

    /**
     * A sheet with the fixture's header and the given rows.
     *
     * @param list<array<int, string>> $rows
     */
    private function sheet(array $rows): string
    {
        $handle = fopen(self::FIXTURE, 'r') ?: throw new \RuntimeException('fixture');
        $header = fgets($handle);
        fclose($handle);
        self::assertIsString($header);
        $lines = [rtrim($header, "\r\n")];
        foreach ($rows as $cells) {
            $lines[] = implode(',', array_map(static fn (string $cell): string => '"'.str_replace('"', '""', $cell).'"', $cells));
        }
        $file = $this->tempFile();
        file_put_contents($file, implode("\r\n", $lines)."\r\n");

        return $file;
    }

    private function tempFile(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'page-texts');
        self::assertIsString($file);
        $this->tempFiles[] = $file;

        return $file;
    }

    /**
     * @return array{int, string}
     */
    private function import(string $file, bool $dryRun = false): array
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $tester = new CommandTester((new Application($kernel))->find('app:cms:import-page-texts'));
        $status = $tester->execute(['file' => $file] + ($dryRun ? ['--dry-run' => true] : []));

        return [$status, $tester->getDisplay()];
    }

    /**
     * @return array{title: ?string, meta_description: ?string, h1: ?string, intro: ?string, sections: list<array{heading: string, body: string}>, faq: list<array{question: string, answer: string}>}
     */
    private function texts(string $slug): array
    {
        $row = $this->connection->fetchAssociative('SELECT title, meta_description, h1, intro, sections, faq FROM landing_pages WHERE slug = ?', [$slug]);
        self::assertIsArray($row, $slug);

        /* @var array{title: ?string, meta_description: ?string, h1: ?string, intro: ?string, sections: list<array{heading: string, body: string}>, faq: list<array{question: string, answer: string}>} */
        return [
            'title' => $row['title'],
            'meta_description' => $row['meta_description'],
            'h1' => $row['h1'],
            'intro' => $row['intro'],
            'sections' => json_decode((string) $row['sections'], true, flags: \JSON_THROW_ON_ERROR),
            'faq' => json_decode((string) $row['faq'], true, flags: \JSON_THROW_ON_ERROR),
        ];
    }

    private function updatedAt(string $slug): string
    {
        return (string) $this->connection->fetchOne('SELECT updated_at FROM landing_pages WHERE slug = ?', [$slug]);
    }

    private function auditCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT count(*) FROM admin_audit_log');
    }
}
