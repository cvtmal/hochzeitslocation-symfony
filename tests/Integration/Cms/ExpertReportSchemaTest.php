<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Factory\VenueFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The constraints of expert_reports (#22), proven with raw SQL on one report inside a rolled-back
 * transaction. test_every_constraint_has_a_rejection_case() fails for a new constraint without a
 * case here.
 */
final class ExpertReportSchemaTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase {
        setUp as private openTransaction;
    }

    private const MIGRATION_FILE = 'migrations/Version20261229220111.php';

    /** Its reference from contribution_submissions (#106) points at this table, so it goes first and comes back last. */
    private const DRAFT_MIGRATION_FILE = 'migrations/Version20261231212314.php';

    private const AUTHOR_ID = '019b1a00-0000-7000-8000-000000000001';

    private const REPORT_ID = '019b1a00-0000-7000-8000-000000000002';

    private const UPDATE = "UPDATE expert_reports SET %s WHERE slug = 'moschti'";

    private const INSERT = "INSERT INTO expert_reports (id, slug, h1, venue_id, author_id) SELECT %s, '%s', 'Bericht', id, '".self::AUTHOR_ID."' FROM venues LIMIT 1";

    protected function setUp(): void
    {
        $this->openTransaction();
        VenueFactory::createOne();
        $this->connection->executeStatement("INSERT INTO authors (id, slug, name) VALUES (?, 'dj', 'DJ')", [self::AUTHOR_ID]);
        $this->connection->executeStatement(\sprintf(self::INSERT, "'".self::REPORT_ID."'", 'moschti'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rejections(): iterable
    {
        yield 'an id twice' => ['pk_expert_reports', \sprintf(self::INSERT, "'".self::REPORT_ID."'", 'andere')];
        yield 'a slug twice' => ['uk_expert_reports_slug', \sprintf(self::INSERT, 'uuidv7()', 'moschti')];
        yield 'a slug with a capital' => ['chk_expert_reports_slug', \sprintf(self::UPDATE, "slug = 'Moschti'")];
        yield 'a slug with a slash' => ['chk_expert_reports_slug', \sprintf(self::UPDATE, "slug = 'moschti/staefa'")];
        yield 'a video of another host' => ['chk_expert_reports_video_url', \sprintf(self::UPDATE, "video_url = 'https://example.ch/watch?v=dQw4w9WgXcQ'")];
        yield 'a video link in another form' => ['chk_expert_reports_video_url', \sprintf(self::UPDATE, "video_url = 'https://youtu.be/dQw4w9WgXcQ'")];
        yield 'an unknown cover extension' => ['chk_expert_reports_cover_extension', \sprintf(self::UPDATE, "cover = '{}', cover_extension = 'gif'")];
        yield 'a cover without an extension' => ['chk_expert_reports_cover', \sprintf(self::UPDATE, "cover = '{}'")];
        yield 'an extension without a cover' => ['chk_expert_reports_cover', \sprintf(self::UPDATE, "cover_extension = 'jpg'")];
        yield 'an unknown venue' => ['fk_expert_reports_venue_id', \sprintf(self::UPDATE, 'venue_id = uuidv7()')];
        yield 'an unknown author' => ['fk_expert_reports_author_id', \sprintf(self::UPDATE, 'author_id = uuidv7()')];
        yield 'deleting an author who has a report' => ['fk_expert_reports_author_id', "DELETE FROM authors WHERE slug = 'dj'"];
    }

    #[DataProvider('rejections')]
    public function test_constraint_rejects(string $constraint, string $statement): void
    {
        try {
            $this->connection->executeStatement($statement);
            self::fail(\sprintf('The statement should violate %s.', $constraint));
        } catch (DriverException $exception) {
            self::assertStringContainsString('"'.$constraint.'"', $exception->getMessage());
        }
    }

    public function test_valid_values_are_accepted(): void
    {
        self::assertSame(1, (int) $this->connection->executeStatement(\sprintf(self::UPDATE, "cover = '{}', cover_extension = 'webp', quote = 'Zitat', published_on = '2026-12-13', video_url = 'https://vimeo.com/76979871'")));
    }

    public function test_a_deleted_venue_takes_its_reports_along(): void
    {
        $this->connection->executeStatement('DELETE FROM venues');

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM expert_reports'));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM authors'));
    }

    public function test_every_constraint_has_a_rejection_case(): void
    {
        $names = $this->connection->fetchFirstColumn(
            "SELECT conname FROM pg_constraint WHERE conrelid = 'expert_reports'::regclass AND contype IN ('c', 'u', 'f', 'p') ORDER BY conname",
        );
        $tested = array_values(array_unique(array_map(static fn (array $case): string => $case[0], iterator_to_array(self::rejections()))));
        sort($tested);

        self::assertSame($names, $tested);
    }

    /**
     * Postgres DDL is transactional, so the test's rollback restores the table.
     */
    public function test_down_reverses_up(): void
    {
        $this->runMigration('down', self::DRAFT_MIGRATION_FILE);
        $this->runMigration('down');
        self::assertNull($this->connection->fetchOne("SELECT to_regclass('expert_reports')"));

        $this->runMigration('up');
        self::assertSame('expert_reports', $this->connection->fetchOne("SELECT to_regclass('expert_reports')::text"));
        $this->runMigration('up', self::DRAFT_MIGRATION_FILE);
    }

    private function runMigration(string $direction, string $path = self::MIGRATION_FILE): void
    {
        $file = \dirname(__DIR__, 3).'/'.$path;
        require_once $file;
        $class = 'DoctrineMigrations\\'.basename($file, '.php');
        $migration = new $class($this->connection, new NullLogger());
        self::assertInstanceOf(AbstractMigration::class, $migration);
        'up' === $direction ? $migration->up(new Schema()) : $migration->down(new Schema());

        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement());
        }
    }
}
