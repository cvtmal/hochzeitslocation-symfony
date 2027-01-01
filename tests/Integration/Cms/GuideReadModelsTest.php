<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\ReadModel\GuideEditorQuery;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The back office's guide read model (#80) against `app_test`: the editor's row with criteria, FAQ, date and stale token.
 */
final class GuideReadModelsTest extends KernelTestCase
{
    use RollsBackDatabase;

    private const string TONI = '01890000-0000-7000-8000-000000000001';
    private const string DRAFT = '01890000-0000-7000-8000-0000000000a1';
    private const string LIVE = '01890000-0000-7000-8000-0000000000a3';

    public function test_the_editor_row_carries_every_field_and_the_token(): void
    {
        $this->seed();

        $guide = (new GuideEditorQuery($this->connection))->byId(self::LIVE);

        self::assertNotNull($guide);
        self::assertSame(
            ['live', 'Titel', 'Meta', 'Live-Titel', 'Intro', '## Teil', ['canton' => 'zh', 'ceremony' => ['free_ceremony']], 'Passende Locations', [['question' => 'Wie?', 'answer' => 'So.']], self::TONI, '2026-01-15'],
            [$guide->slug, $guide->title, $guide->metaDescription, $guide->h1, $guide->intro, $guide->body, $guide->criteria, $guide->listHeading, $guide->faq, $guide->authorId, $guide->publishedOn],
        );
        self::assertTrue($guide->isPublished());
        self::assertSame((string) strtotime('2026-12-13 10:00:00+00'), $guide->loadedAt);

        $draft = (new GuideEditorQuery($this->connection))->byId(self::DRAFT);
        self::assertNotNull($draft);
        self::assertSame([[], [], null, null], [$draft->criteria, $draft->faq, $draft->title, $draft->publishedOn]);
        self::assertFalse($draft->isPublished());
        self::assertNull((new GuideEditorQuery($this->connection))->byId('01890000-0000-7000-8000-00000000ffff'));
        self::assertNull((new GuideEditorQuery($this->connection))->byId('not-a-uuid'));
    }

    private function seed(): void
    {
        $this->connection->executeStatement("INSERT INTO authors (id, slug, name) VALUES (?, 'toni', 'Toni')", [self::TONI]);
        $this->connection->executeStatement(
            "INSERT INTO guides (id, slug, h1, author_id, updated_at) VALUES (?, 'entwurf', 'Entwurf', ?, '2026-12-11 10:00:00+00')",
            [self::DRAFT, self::TONI],
        );
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO guides (id, slug, title, meta_description, h1, intro, body, criteria, list_heading, faq, author_id, published_on, updated_at)
                VALUES (?, 'live', 'Titel', 'Meta', 'Live-Titel', 'Intro', '## Teil', '{"ceremony": ["free_ceremony"], "canton": "zh"}', 'Passende Locations',
                        '[{"question": "Wie?", "answer": "So."}]', ?, '2026-01-15', '2026-12-13 10:00:00+00')
                SQL,
            [self::LIVE, self::TONI],
        );
    }
}
