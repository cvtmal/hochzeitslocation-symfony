<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\Command\SaveLandingPage;
use App\Cms\ReadModel\LandingPageEdit;
use App\Cms\ReadModel\LandingPageEditQuery;
use App\Cms\ReadModel\LandingPageRow;
use App\Cms\ReadModel\NewRegionPage;
use App\Shared\ValueObject\LandingPageType;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * LandingPageEditQuery (#76, P3) against the 52 seeded pages (#66).
 */
final class LandingPageEditQueryTest extends KernelTestCase
{
    use RollsBackDatabase;

    public function test_the_list_has_every_page_by_type_then_slug(): void
    {
        $rows = $this->query()->list();

        self::assertCount(52, $rows);
        $rank = array_flip(['region', 'kind', 'modifier', 'combo']);
        $order = array_map(static fn (LandingPageRow $row): array => [$rank[$row->type->value], $row->slug], $rows);
        $sorted = $order;
        sort($sorted);
        self::assertSame($sorted, $order);
        self::assertSame('zug', $rows[36]->slug);
        self::assertSame(LandingPageType::Kind, $rows[37]->type);
        self::assertSame('zuerich/hochzeitssaal', $rows[51]->slug);
    }

    public function test_a_row_carries_name_indexable_and_last_change(): void
    {
        $this->connection->executeStatement("UPDATE landing_pages SET indexable = false, updated_at = '2026-12-01 10:00:00+00' WHERE slug = 'zuerich'");

        $row = $this->row('zuerich');

        self::assertSame($this->pageId('zuerich'), $row->id);
        self::assertSame('Zürich', $row->name);
        self::assertSame(LandingPageType::Region, $row->type);
        self::assertFalse($row->indexable);
        self::assertSame('2026-12-01T10:00:00+00:00', $row->updatedAt->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));
    }

    public function test_by_id_loads_a_region_page_as_the_command_takes_it(): void
    {
        $page = $this->query()->byId($this->pageId('zuerich'));

        self::assertInstanceOf(LandingPageEdit::class, $page);
        self::assertSame('zuerich', $page->slug);
        self::assertSame('Zürich', $page->name);
        self::assertSame(LandingPageType::Region, $page->type);
        self::assertSame('zuerich', $page->regionSlug);
        self::assertSame([], $page->criteria);
        self::assertNull($page->parentSlug);
        self::assertSame('hochzeitslocation zürich', $page->mainKeyword);
        self::assertTrue($page->indexable);
        self::assertNull($page->title);
        self::assertSame([], $page->sections);
        self::assertSame([], $page->faq);
        self::assertSame($this->loadedAt('zuerich'), $page->loadedAt);
    }

    public function test_by_id_loads_a_combination_with_parent_and_criteria(): void
    {
        $page = $this->query()->byId($this->pageId('zuerich/hochzeitssaal'));

        self::assertInstanceOf(LandingPageEdit::class, $page);
        self::assertSame(LandingPageType::Combo, $page->type);
        self::assertSame('zuerich', $page->regionSlug);
        self::assertSame('zuerich', $page->parentSlug);
        self::assertEquals(['kind' => ['hall'], 'capacity_min' => '80'], $page->criteria);
    }

    public function test_saved_texts_come_back_as_lists_with_a_fresh_token(): void
    {
        $page = $this->query()->byId($this->pageId('zuerich'));
        self::assertInstanceOf(LandingPageEdit::class, $page);
        $this->bus()->dispatch(new SaveLandingPage(
            $page->id, $page->slug, $page->name, $page->type, $page->regionSlug, $page->criteria, $page->parentSlug,
            $page->mainKeyword, $page->indexable, 'Ein Titel', 'Eine Beschreibung', 'Eine H1', 'Eine Einleitung.',
            [['heading' => 'Erster', 'body' => 'Text eins']],
            [['question' => 'Warum?', 'answer' => 'Darum.'], ['question' => 'Wann?', 'answer' => 'Jetzt.']],
        ));

        $saved = $this->query()->byId($page->id);

        self::assertInstanceOf(LandingPageEdit::class, $saved);
        self::assertSame('Ein Titel', $saved->title);
        self::assertSame('Eine Beschreibung', $saved->metaDescription);
        self::assertSame('Eine H1', $saved->h1);
        self::assertSame('Eine Einleitung.', $saved->intro);
        self::assertSame([['heading' => 'Erster', 'body' => 'Text eins']], $saved->sections);
        self::assertSame([['question' => 'Warum?', 'answer' => 'Darum.'], ['question' => 'Wann?', 'answer' => 'Jetzt.']], $saved->faq);
        self::assertSame($this->loadedAt('zuerich'), $saved->loadedAt);
    }

    public function test_an_unknown_or_malformed_id_is_null(): void
    {
        self::assertNull($this->query()->byId('0190a5b4-0000-7000-8000-000000000000'));
        self::assertNull($this->query()->byId('not-a-uuid'));
    }

    public function test_the_page_of_a_region_is_its_region_page(): void
    {
        self::assertSame($this->pageId('zuerich'), $this->query()->pageOfRegion('zuerich'));
        self::assertNull($this->query()->pageOfRegion('nirgendwo'));
    }

    public function test_a_new_region_page_starts_from_the_region_and_its_parent_page(): void
    {
        self::assertEquals(new NewRegionPage('zuercher-oberland', 'Zürcher Oberland', 'zuerich'), $this->query()->newRegionPage('zuercher-oberland'));
        self::assertEquals(new NewRegionPage('zuerich', 'Zürich', null), $this->query()->newRegionPage('zuerich'));
        self::assertNull($this->query()->newRegionPage('nirgendwo'));
    }

    private function row(string $slug): LandingPageRow
    {
        foreach ($this->query()->list() as $row) {
            if ($slug === $row->slug) {
                return $row;
            }
        }
        self::fail(\sprintf('No row "%s".', $slug));
    }

    private function pageId(string $slug): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM landing_pages WHERE slug = :slug', ['slug' => $slug]);
        self::assertIsString($id);

        return $id;
    }

    private function loadedAt(string $slug): string
    {
        return (string) $this->connection->fetchOne('SELECT EXTRACT(EPOCH FROM updated_at)::bigint FROM landing_pages WHERE slug = :slug', ['slug' => $slug]);
    }

    private function query(): LandingPageEditQuery
    {
        return new LandingPageEditQuery($this->connection);
    }

    private function bus(): MessageBusInterface
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus;
    }
}
