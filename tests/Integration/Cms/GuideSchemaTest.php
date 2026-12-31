<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The constraints of authors, guides (#80) and article_images (#24.6), proven with raw SQL on one author and one guide
 * inside a rolled-back transaction. test_every_constraint_has_a_rejection_case() fails for a
 * new constraint without a case here.
 */
final class GuideSchemaTest extends KernelTestCase
{
    /**
     * Migrations are loaded by path, not autoloaded, so the class is named from the file and
     * stays out of PHPStan's sight.
     */
    private const MIGRATION_FILE = 'migrations/Version20261213121632.php';

    private const MEDIA_MIGRATION_FILE = 'migrations/Version20261229202037.php';

    /** Its expert_reports (#22) point at authors, so it goes first and comes back last. */
    private const REPORTS_MIGRATION_FILE = 'migrations/Version20261229220111.php';

    /** Its reference from contribution_submissions (#106) points at expert_reports, so it goes before them. */
    private const DRAFT_MIGRATION_FILE = 'migrations/Version20261231212314.php';

    /** Its reference from contribution_submissions (#108) points at guides, so it goes before them. */
    private const GUIDE_DRAFT_MIGRATION_FILE = 'migrations/Version20261231222247.php';

    private const AUTHOR_ID = '019b1a00-0000-7000-8000-000000000001';

    private const GUIDE_ID = '019b1a00-0000-7000-8000-000000000002';

    private const UPDATE_AUTHOR = "UPDATE authors SET %s WHERE slug = 'anna-muster'";

    private const UPDATE_GUIDE = "UPDATE guides SET %s WHERE slug = 'freie-trauung'";

    private const INSERT_AUTHOR = "INSERT INTO authors (id, slug, name) VALUES (%s, '%s', 'Beat Beispiel')";

    private const INSERT_GUIDE = "INSERT INTO guides (id, slug, h1, author_id) VALUES (%s, '%s', 'Apéro', '".self::AUTHOR_ID."')";

    private const INSERT_IMAGE = "INSERT INTO article_images (id, basename, extension, image) VALUES (%s, '%s', '%s', '{}')";

    private Connection $connection;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
        $this->connection->executeStatement(\sprintf(self::INSERT_AUTHOR, "'".self::AUTHOR_ID."'", 'anna-muster'));
        $this->connection->executeStatement(\sprintf(self::INSERT_GUIDE, "'".self::GUIDE_ID."'", 'freie-trauung'));
        $this->connection->executeStatement(\sprintf(self::INSERT_IMAGE, "'".self::GUIDE_ID."'", 'bild-1', 'jpg'));
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rejections(): iterable
    {
        yield 'an author id twice' => ['pk_authors', \sprintf(self::INSERT_AUTHOR, "'".self::AUTHOR_ID."'", 'beat-beispiel')];
        yield 'an author slug twice' => ['uk_authors_slug', \sprintf(self::INSERT_AUTHOR, 'uuidv7()', 'anna-muster')];
        yield 'author slug with a capital' => ['chk_authors_slug', \sprintf(self::UPDATE_AUTHOR, "slug = 'Anna-muster'")];
        yield 'author slug with a slash' => ['chk_authors_slug', \sprintf(self::UPDATE_AUTHOR, "slug = 'anna/muster'")];
        yield 'author slug with a double hyphen' => ['chk_authors_slug', \sprintf(self::UPDATE_AUTHOR, "slug = 'anna--muster'")];
        yield 'an unknown photo extension' => ['chk_authors_photo_extension', \sprintf(self::UPDATE_AUTHOR, "photo = '{}', photo_extension = 'gif'")];
        yield 'a photo without an extension' => ['chk_authors_photo', \sprintf(self::UPDATE_AUTHOR, "photo = '{}'")];
        yield 'an extension without a photo' => ['chk_authors_photo', \sprintf(self::UPDATE_AUTHOR, "photo_extension = 'jpg'")];
        yield 'an Instagram address without https' => ['chk_authors_instagram', \sprintf(self::UPDATE_AUTHOR, "instagram = 'http://www.instagram.com/anna'")];
        yield 'a guide id twice' => ['pk_guides', \sprintf(self::INSERT_GUIDE, "'".self::GUIDE_ID."'", 'apero')];
        yield 'a guide slug twice' => ['uk_guides_slug', \sprintf(self::INSERT_GUIDE, 'uuidv7()', 'freie-trauung')];
        yield 'guide slug autor' => ['chk_guides_slug', \sprintf(self::UPDATE_GUIDE, "slug = 'autor'")];
        yield 'guide slug with a capital' => ['chk_guides_slug', \sprintf(self::UPDATE_GUIDE, "slug = 'Freie-trauung'")];
        yield 'guide slug with a slash' => ['chk_guides_slug', \sprintf(self::UPDATE_GUIDE, "slug = 'freie/trauung'")];
        yield 'criteria that are a list' => ['chk_guides_criteria', \sprintf(self::UPDATE_GUIDE, "criteria = '[]'")];
        yield 'faq that is no list' => ['chk_guides_faq', \sprintf(self::UPDATE_GUIDE, "faq = '{}'")];
        yield 'an unknown author' => ['fk_guides_author_id', \sprintf(self::UPDATE_GUIDE, 'author_id = uuidv7()')];
        yield 'a video of another host' => ['chk_guides_video_url', \sprintf(self::UPDATE_GUIDE, "video_url = 'https://example.ch/watch?v=dQw4w9WgXcQ'")];
        yield 'a video link in another form' => ['chk_guides_video_url', \sprintf(self::UPDATE_GUIDE, "video_url = 'https://youtu.be/dQw4w9WgXcQ'")];
        yield 'an image id twice' => ['pk_article_images', \sprintf(self::INSERT_IMAGE, "'".self::GUIDE_ID."'", 'bild-2', 'jpg')];
        yield 'an image basename twice' => ['uk_article_images_basename', \sprintf(self::INSERT_IMAGE, 'uuidv7()', 'bild-1', 'jpg')];
        yield 'an unknown image extension' => ['chk_article_images_extension', \sprintf(self::INSERT_IMAGE, 'uuidv7()', 'bild-2', 'gif')];
        yield 'deleting an author who has a guide' => ['fk_guides_author_id', "DELETE FROM authors WHERE slug = 'anna-muster'"];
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
        self::assertSame(1, (int) $this->connection->executeStatement(\sprintf(self::UPDATE_AUTHOR, "photo = '{}', photo_extension = 'webp', role = 'Redaktion', bio = 'Text', link_url = 'https://example.ch', instagram = 'https://www.instagram.com/anna'")));
        self::assertSame(1, (int) $this->connection->executeStatement(\sprintf(self::UPDATE_GUIDE, "slug = 'autor-tipps', criteria = '{\"ceremony\":[\"civil\"]}', faq = '[{}]', title = 'Titel', meta_description = 'Text', intro = 'Text', body = '## Teil', list_heading = 'Locations', published_on = '2026-12-13', video_url = 'https://vimeo.com/76979871'")));
        self::assertSame(1, (int) $this->connection->executeStatement(\sprintf(self::INSERT_AUTHOR, 'uuidv7()', 'autor')));
    }

    public function test_the_defaults(): void
    {
        self::assertSame(
            ['body' => '', 'criteria' => '{}', 'faq' => '[]', 'unset' => true, 'stamped' => true],
            $this->connection->fetchAssociative(<<<'SQL'
                SELECT
                    body,
                    criteria::text AS criteria,
                    faq::text AS faq,
                    (title IS NULL AND meta_description IS NULL AND intro IS NULL AND list_heading IS NULL AND published_on IS NULL) AS unset,
                    (created_at IS NOT NULL AND updated_at IS NOT NULL) AS stamped
                FROM guides WHERE slug = 'freie-trauung'
                SQL),
        );
        self::assertSame(
            ['unset' => true, 'stamped' => true],
            $this->connection->fetchAssociative(<<<'SQL'
                SELECT
                    (role IS NULL AND bio IS NULL AND link_url IS NULL AND instagram IS NULL AND photo IS NULL AND photo_extension IS NULL) AS unset,
                    (created_at IS NOT NULL AND updated_at IS NOT NULL) AS stamped
                FROM authors WHERE slug = 'anna-muster'
                SQL),
        );
    }

    public function test_every_constraint_has_a_rejection_case(): void
    {
        $names = $this->connection->fetchFirstColumn(
            "SELECT conname FROM pg_constraint WHERE conrelid::regclass::text IN ('authors', 'guides', 'article_images') AND contype IN ('c', 'u', 'f', 'p')",
        );
        $tested = array_values(array_unique(array_map(static fn (array $case): string => $case[0], iterator_to_array(self::rejections()))));

        self::assertNotEmpty($names);
        foreach ($names as $name) {
            self::assertContains($name, $tested, $name.' has no rejection case');
        }
        foreach ($tested as $name) {
            self::assertContains($name, $names, $name.' is not a constraint of these tables');
        }
    }

    /**
     * Postgres DDL is transactional, so down() and up() run inside the test's transaction and
     * the rollback restores the tables.
     */
    public function test_down_reverses_up(): void
    {
        $this->runMigration('down', self::GUIDE_DRAFT_MIGRATION_FILE);
        $this->runMigration('down', self::DRAFT_MIGRATION_FILE);
        $this->runMigration('down', self::REPORTS_MIGRATION_FILE);
        $this->runMigration('down', self::MEDIA_MIGRATION_FILE);
        self::assertNull($this->connection->fetchOne("SELECT to_regclass('article_images')"));
        $this->runMigration('up', self::MEDIA_MIGRATION_FILE);
        self::assertSame('article_images', $this->connection->fetchOne("SELECT to_regclass('article_images')::text"));

        $this->runMigration('down');
        self::assertNull($this->connection->fetchOne("SELECT to_regclass('guides')"));
        self::assertNull($this->connection->fetchOne("SELECT to_regclass('authors')"));

        $this->runMigration('up');
        self::assertSame('guides', $this->connection->fetchOne("SELECT to_regclass('guides')::text"));
        self::assertSame('authors', $this->connection->fetchOne("SELECT to_regclass('authors')::text"));
        $this->runMigration('up', self::REPORTS_MIGRATION_FILE);
        $this->runMigration('up', self::DRAFT_MIGRATION_FILE);
        $this->runMigration('up', self::GUIDE_DRAFT_MIGRATION_FILE);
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
