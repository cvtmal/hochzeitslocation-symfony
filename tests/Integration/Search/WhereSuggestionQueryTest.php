<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use App\Search\ReadModel\WhereSuggestion;
use App\Search\ReadModel\WhereSuggestionQuery;
use App\Tests\Integration\Geo\ImportsTownDataset;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * WhereSuggestionQuery (#72) against the 38 seeded regions, their 53 seeded landing pages and
 * the real towns dataset, in a transaction that tearDown rolls back (one case deletes a page).
 */
final class WhereSuggestionQueryTest extends KernelTestCase
{
    use ImportsTownDataset;

    private Connection $connection;
    private WhereSuggestionQuery $query;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
        $query = self::getContainer()->get(WhereSuggestionQuery::class);
        self::assertInstanceOf(WhereSuggestionQuery::class, $query);
        $this->query = $query;
    }

    protected function tearDown(): void
    {
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        parent::tearDown();
    }

    public function test_vierwald_suggests_the_lake_first(): void
    {
        $first = $this->query->suggest('Vierwald')[0] ?? null;

        self::assertInstanceOf(WhereSuggestion::class, $first);
        self::assertSame(WhereSuggestion::LAKE, $first->type);
        self::assertSame('Vierwaldstättersee', $first->label);
        self::assertSame('region:vierwaldstaettersee', $first->value);
        self::assertSame('vierwaldstaettersee', $first->pageSlug);
        self::assertSame('vierwaldstaettersee', $first->regionSlug);
        self::assertTrue($first->isRegion());
    }

    public function test_spelling_variants_find_the_zurich_region_before_towns(): void
    {
        foreach (['zuerich', 'zurich', 'zürich'] as $q) {
            $suggestions = $this->query->suggest($q);

            self::assertSame('region:zuerich', $suggestions[0]->value, $q);
            self::assertSame(WhereSuggestion::REGION, $suggestions[0]->type, $q);
            $types = array_map(static fn (WhereSuggestion $s): string => $s->type, $suggestions);
            self::assertContains(WhereSuggestion::TOWN, $types, $q);
            $firstTown = array_search(WhereSuggestion::TOWN, $types, true);
            self::assertIsInt($firstTown);
            foreach (\array_slice($suggestions, $firstTown) as $suggestion) {
                self::assertSame(WhereSuggestion::TOWN, $suggestion->type, $q.': towns come after every region, and no canton');
            }
        }
    }

    public function test_a_typo_finds_a_region_by_trigram(): void
    {
        // "Vierwaldstätersee" (one t short) is neither a name nor a word prefix of the lake, so only
        // the trigram operator finds it: word_similarity 0.857 against the 0.6 default threshold.
        $first = $this->query->suggest('Vierwaldstätersee')[0] ?? null;

        self::assertInstanceOf(WhereSuggestion::class, $first);
        self::assertSame('region:vierwaldstaettersee', $first->value);
    }

    public function test_a_region_is_suggested_by_its_name_and_by_its_alias(): void
    {
        foreach (['Zentralschweiz', 'Innerschweiz', 'innerschw', 'Inerschweiz'] as $q) {
            $first = $this->query->suggest($q)[0] ?? null;

            self::assertInstanceOf(WhereSuggestion::class, $first, $q);
            self::assertSame('region:zentralschweiz', $first->value, $q);
            self::assertSame('Zentralschweiz', $first->label, $q);
        }
    }

    public function test_a_postcode_suggests_no_region_and_kriens_first(): void
    {
        $suggestions = $this->query->suggest('6010');

        self::assertNotSame([], $suggestions);
        self::assertSame(WhereSuggestion::TOWN, $suggestions[0]->type);
        self::assertSame('6010 Kriens', $suggestions[0]->label);
        self::assertSame('town:'.$this->kriensId(), $suggestions[0]->value);
        foreach ($suggestions as $suggestion) {
            self::assertFalse($suggestion->isRegion());
        }
    }

    public function test_at_most_four_regions_and_eight_items(): void
    {
        // "b" is the prefix of five regions (Basel, Baselland, Bern, Bielersee & Seeland, Bodensee).
        $suggestions = $this->query->suggest('b');

        self::assertCount(WhereSuggestionQuery::LIMIT, $suggestions);
        $regions = array_filter($suggestions, static fn (WhereSuggestion $s): bool => $s->isRegion());
        self::assertCount(WhereSuggestionQuery::REGIONS, $regions);
    }

    public function test_input_without_letters_or_digits_is_empty(): void
    {
        self::assertSame([], $this->query->suggest(''));
        self::assertSame([], $this->query->suggest('--'));
        self::assertNull($this->query->first('  '));
    }

    public function test_a_region_without_a_region_page_is_not_suggested(): void
    {
        self::assertSame('region:zug', $this->query->first('Zug')?->value);

        $this->connection->executeStatement("DELETE FROM landing_pages WHERE slug = 'zug'");

        foreach ($this->query->suggest('Zug') as $suggestion) {
            self::assertNotSame('region:zug', $suggestion->value);
        }
        self::assertNull($this->query->byValue('region:zug'));
    }

    public function test_by_value_resolves_regions_and_towns(): void
    {
        $luzern = $this->query->byValue('region:luzern');
        self::assertInstanceOf(WhereSuggestion::class, $luzern);
        self::assertSame(WhereSuggestion::REGION, $luzern->type);
        self::assertSame('luzern', $luzern->pageSlug);
        self::assertSame('Luzern', $luzern->label);

        $kriens = $this->query->byValue('town:'.$this->kriensId());
        self::assertInstanceOf(WhereSuggestion::class, $kriens);
        self::assertSame('6010 Kriens', $kriens->label);
        self::assertSame($this->kriensId(), $kriens->townId);

        foreach (['region:nope', 'region:Bad Slug', 'region:', 'town:not-a-uuid', 'town:'.Uuid::v7()->toRfc4122(), 'luzern', ''] as $value) {
            self::assertNull($this->query->byValue($value), $value);
        }
    }

    private function kriensId(): string
    {
        $id = $this->connection->fetchOne("SELECT id FROM towns WHERE zip = '6010' AND name = 'Kriens'");
        self::assertIsString($id);

        return $id;
    }
}
