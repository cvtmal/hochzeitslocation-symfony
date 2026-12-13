<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\Command\SaveLandingPage;
use App\Cms\ReadModel\LandingPageTexts;
use App\Cms\ReadModel\LandingPageTextsQuery;
use App\Shared\ValueObject\LandingPageType;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * LandingPageTextsQuery against the 52 seeded pages (#66, #75).
 */
final class LandingPageTextsQueryTest extends KernelTestCase
{
    use RollsBackDatabase;

    public function test_every_seeded_page_comes_back_keyed_by_slug(): void
    {
        $pages = $this->query()->all();

        self::assertCount(52, $pages);
        foreach ($pages as $slug => $page) {
            self::assertSame($slug, $page->slug);
        }
    }

    public function test_a_region_page_has_its_region_and_no_criteria(): void
    {
        $page = $this->query()->all()['zuerich'];

        self::assertSame($this->pageId('zuerich'), $page->id);
        self::assertSame('Zürich', $page->name);
        self::assertSame(LandingPageType::Region, $page->type);
        self::assertSame('zuerich', $page->regionSlug);
        self::assertSame([], $page->criteria);
        self::assertNull($page->parentSlug);
        self::assertSame('hochzeitslocation zürich', $page->mainKeyword);
        self::assertSame([], $page->sections);
        self::assertSame([], $page->faq);
    }

    public function test_a_combination_page_has_its_parent_and_criteria(): void
    {
        $page = $this->query()->all()['zuerich/hochzeitssaal'];

        self::assertSame(LandingPageType::Combo, $page->type);
        self::assertSame('zuerich', $page->regionSlug);
        self::assertSame('zuerich', $page->parentSlug);
        self::assertEquals(['kind' => ['hall'], 'capacity_min' => '80'], $page->criteria);
    }

    public function test_saved_texts_come_back_as_lists_with_the_stale_token(): void
    {
        $page = $this->query()->all()['zuerich'];
        $this->bus()->dispatch(new SaveLandingPage(
            $page->id, $page->slug, $page->name, $page->type, $page->regionSlug, $page->criteria, $page->parentSlug,
            $page->mainKeyword, $page->indexable, 'Ein Titel', 'Eine Beschreibung', 'Eine H1', 'Ein [Link](/am-see).',
            [['heading' => 'Erster', 'body' => 'Text eins'], ['heading' => 'Zweiter', 'body' => 'Text zwei']],
            [['question' => 'Warum?', 'answer' => 'Darum.']],
        ));

        $saved = $this->query()->all()['zuerich'];

        self::assertInstanceOf(LandingPageTexts::class, $saved);
        self::assertSame('Ein Titel', $saved->title);
        self::assertSame('Eine Beschreibung', $saved->metaDescription);
        self::assertSame('Eine H1', $saved->h1);
        self::assertSame('Ein [Link](/am-see).', $saved->intro);
        self::assertSame([['heading' => 'Erster', 'body' => 'Text eins'], ['heading' => 'Zweiter', 'body' => 'Text zwei']], $saved->sections);
        self::assertSame([['question' => 'Warum?', 'answer' => 'Darum.']], $saved->faq);
        self::assertSame(
            (string) $this->connection->fetchOne('SELECT EXTRACT(EPOCH FROM updated_at)::bigint FROM landing_pages WHERE slug = :slug', ['slug' => 'zuerich']),
            $saved->loadedAt,
        );
    }

    private function pageId(string $slug): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM landing_pages WHERE slug = :slug', ['slug' => $slug]);
        self::assertIsString($id);

        return $id;
    }

    private function query(): LandingPageTextsQuery
    {
        return new LandingPageTextsQuery($this->connection);
    }

    private function bus(): MessageBusInterface
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus;
    }
}
