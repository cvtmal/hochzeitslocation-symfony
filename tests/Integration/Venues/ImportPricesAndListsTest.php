<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;

/**
 * The #70 fields through app:venues:import (ImportVenueContentHandler): prices in Rappen with the
 * level derived from the menu price, the canonical video link, both lists at positions 1…n, the
 * three answers; a second run (also forced) changes no row; an update replaces both lists whole and
 * a removed menu price lets the hand-set level count again; a bad link fails the venue.
 */
final class ImportPricesAndListsTest extends KernelTestCase
{
    use RunsContentImport;

    public function test_an_import_sets_prices_lists_and_answers_and_a_second_run_changes_nothing(): void
    {
        $this->content->venue('schloss-preise', self::story());

        $this->assertImports();

        self::assertSame(
            ['price_level' => 'medium', 'room_rent_from_rappen' => 150000, 'room_rent_to_rappen' => 350000, 'menu_from_rappen' => 13500, 'minimum_spend_rappen' => 800000, 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'],
            $this->prices('schloss-preise'),
        );
        self::assertSame([[1, 'Hochzeit', 14500, 'per_guest', 'Apéro, Menü, Wein.', 40], [2, 'Apéro', 250000, 'flat', null, null]], $this->packages('schloss-preise'));
        self::assertSame([[1, 'photography', 'Foto Beispiel', 'https://example.ch'], [2, 'dj', 'DJ Fiktiv', null]], $this->partners('schloss-preise'));
        self::assertSame(['Der Blick über den See.', null, 'Früh reservieren.'], $this->answers('schloss-preise'));
        $ids = $this->rowIds('schloss-preise');

        $this->assertImports();
        self::assertStringContainsString('Venues: 1 seen, 0 created, 0 updated, 1 unchanged', $this->display());

        $this->assertImports(['--force' => true]);
        self::assertSame($ids, $this->rowIds('schloss-preise'));
        self::assertSame('medium', $this->prices('schloss-preise')['price_level']);
    }

    public function test_an_update_replaces_the_lists_and_without_a_menu_price_the_hand_set_level_counts(): void
    {
        $this->content->venue('schloss-preise', self::story());
        $this->assertImports();

        $this->content->change('schloss-preise', [
            'prices' => ['menu_from' => null, 'room_rent_to' => null, 'minimum_spend' => null],
            'video' => 'https://vimeo.com/76979871',
            'wedding_packages' => [['title' => 'Apéro', 'price' => 2500, 'price_unit' => 'flat']],
            'partners' => [['category' => 'dj', 'name' => 'DJ Fiktiv'], ['category' => 'photography', 'name' => 'Foto Beispiel', 'website' => 'https://example.ch']],
            'translations' => ['de' => ['answer_unique' => null, 'answer_photo_spot' => 'Der Steg.']],
        ]);

        $this->assertImports();
        self::assertSame(
            ['price_level' => 'exclusive', 'room_rent_from_rappen' => 150000, 'room_rent_to_rappen' => null, 'menu_from_rappen' => null, 'minimum_spend_rappen' => null, 'video_url' => 'https://vimeo.com/76979871'],
            $this->prices('schloss-preise'),
        );
        self::assertSame([[1, 'Apéro', 250000, 'flat', null, null]], $this->packages('schloss-preise'));
        self::assertSame([[1, 'dj', 'DJ Fiktiv', null], [2, 'photography', 'Foto Beispiel', 'https://example.ch']], $this->partners('schloss-preise'));
        self::assertSame([null, 'Der Steg.', 'Früh reservieren.'], $this->answers('schloss-preise'));
    }

    public function test_a_folder_without_the_fields_clears_them(): void
    {
        $this->content->venue('schloss-preise', self::story());
        $this->assertImports();

        $this->content->change('schloss-preise', ['prices' => null, 'video' => null, 'wedding_packages' => null, 'partners' => null, 'translations' => ['de' => ['answer_unique' => null, 'answer_tip' => null]]]);

        $this->assertImports();
        self::assertSame(
            ['price_level' => 'exclusive', 'room_rent_from_rappen' => null, 'room_rent_to_rappen' => null, 'menu_from_rappen' => null, 'minimum_spend_rappen' => null, 'video_url' => null],
            $this->prices('schloss-preise'),
        );
        self::assertSame([], $this->packages('schloss-preise'));
        self::assertSame([], $this->partners('schloss-preise'));
        self::assertSame([null, null, null], $this->answers('schloss-preise'));
    }

    public function test_a_video_of_another_host_fails_the_venue(): void
    {
        $this->content->venue('schloss-preise', ['video' => 'https://example.com/v']);

        self::assertSame(Command::FAILURE, $this->import());
        self::assertStringContainsString('schloss-preise: /video: not a YouTube or Vimeo video link', $this->display());
        self::assertFalse($this->venueRow('schloss-preise'));
    }

    /**
     * @param array<string, mixed> $options
     */
    private function assertImports(array $options = []): void
    {
        self::assertSame(Command::SUCCESS, $this->import($options), $this->display());
    }

    /**
     * @return array<string, mixed>
     */
    private static function story(): array
    {
        return [
            'price_level' => 'exclusive',
            'prices' => ['room_rent_from' => 1500, 'room_rent_to' => 3500, 'menu_from' => 135, 'minimum_spend' => 8000],
            'video' => 'https://youtu.be/dQw4w9WgXcQ',
            'wedding_packages' => [
                ['title' => 'Hochzeit', 'price' => 145, 'price_unit' => 'per_guest', 'content' => 'Apéro, Menü, Wein.', 'min_guests' => 40],
                ['title' => 'Apéro', 'price' => 2500, 'price_unit' => 'flat'],
            ],
            'partners' => [
                ['category' => 'photography', 'name' => 'Foto Beispiel', 'website' => 'https://example.ch'],
                ['category' => 'dj', 'name' => 'DJ Fiktiv'],
            ],
            'translations' => ['de' => ['answer_unique' => 'Der Blick über den See.', 'answer_tip' => 'Früh reservieren.']],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function prices(string $key): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT price_level, room_rent_from_rappen, room_rent_to_rappen, menu_from_rappen, minimum_spend_rappen, video_url FROM venues WHERE content_key = ?',
            [$key],
        );
        self::assertIsArray($row);

        return $row;
    }

    /**
     * @return list<list<mixed>>
     */
    private function packages(string $key): array
    {
        return array_map(array_values(...), $this->connection->fetchAllAssociative(
            'SELECT position, title, price_rappen, price_unit, content, min_guests FROM venue_wedding_packages WHERE venue_id = ? ORDER BY position',
            [$this->venueId($key)],
        ));
    }

    /**
     * @return list<list<mixed>>
     */
    private function partners(string $key): array
    {
        return array_map(array_values(...), $this->connection->fetchAllAssociative(
            'SELECT position, category, name, website FROM venue_partners WHERE venue_id = ? ORDER BY position',
            [$this->venueId($key)],
        ));
    }

    /**
     * @return list<mixed>
     */
    private function answers(string $key): array
    {
        $row = $this->connection->fetchNumeric("SELECT answer_unique, answer_photo_spot, answer_tip FROM venue_translations WHERE venue_id = ? AND locale = 'de'", [$this->venueId($key)]);
        self::assertIsArray($row);

        return $row;
    }

    /**
     * @return list<mixed> the ids of both lists' rows, packages first
     */
    private function rowIds(string $key): array
    {
        return $this->connection->fetchFirstColumn(
            'SELECT id FROM (SELECT id, 1 AS list, position FROM venue_wedding_packages WHERE venue_id = :id UNION ALL SELECT id, 2, position FROM venue_partners WHERE venue_id = :id) AS list_rows ORDER BY list, position',
            ['id' => $this->venueId($key)],
        );
    }
}
