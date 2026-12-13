<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;

/**
 * The #79 fields through app:venues:import (ImportVenueContentHandler): external caterer fee in
 * Rappen, curfew extension, hotel distance, billing, offer period and text, and the new term
 * groups and codes; a second run changes nothing, a folder without the keys clears them, and a
 * reversed offer period fails the venue.
 */
final class ImportAusstattungTest extends KernelTestCase
{
    use RunsContentImport;

    public function test_an_import_sets_the_ausstattung_fields_and_a_second_run_changes_nothing(): void
    {
        $this->content->venue('schloss-ausstattung', self::ausstattung());

        $this->assertImports();

        self::assertSame(
            ['external_caterer_fee_rappen' => 50000, 'curfew_extendable' => true, 'hotel_nearby_km' => '1.5', 'legal_name' => 'Schloss Beispiel AG', 'billing_address' => "Schloss Beispiel AG\nSeestrasse 1\n8001 Zürich", 'offer_from' => '2027-01-01', 'offer_until' => '2027-03-31'],
            $this->fields('schloss-ausstattung'),
        );
        self::assertSame('Im Winter 10 % Rabatt.', $this->offerText('schloss-ausstattung'));
        self::assertSame(
            ['amenity' => ['dogs_allowed', 'wedding_suite'], 'ceremony' => ['free_ceremony_outdoor'], 'dining' => ['drinks_flat_rate'], 'rules' => ['candles', 'live_band'], 'service' => ['coordinator'], 'surroundings' => ['outdoor_apero'], 'table_shape' => ['long_table', 'round_tables'], 'technology' => ['microphone']],
            $this->terms('schloss-ausstattung'),
        );

        $this->assertImports();
        self::assertStringContainsString('Venues: 1 seen, 0 created, 0 updated, 1 unchanged', $this->display());
    }

    public function test_a_folder_without_the_fields_clears_them(): void
    {
        $this->content->venue('schloss-ausstattung', self::ausstattung());
        $this->assertImports();

        $this->content->change('schloss-ausstattung', [
            'prices' => null, 'overnight' => null, 'billing' => null, 'offer' => null, 'terms' => null,
            'party' => ['curfew_extendable' => null],
            'translations' => ['de' => ['offer' => null]],
        ]);

        $this->assertImports();
        self::assertSame(
            ['external_caterer_fee_rappen' => null, 'curfew_extendable' => null, 'hotel_nearby_km' => null, 'legal_name' => null, 'billing_address' => null, 'offer_from' => null, 'offer_until' => null],
            $this->fields('schloss-ausstattung'),
        );
        self::assertNull($this->offerText('schloss-ausstattung'));
        self::assertSame([], $this->terms('schloss-ausstattung'));
    }

    public function test_a_reversed_offer_period_fails_the_venue(): void
    {
        $this->content->venue('schloss-ausstattung', ['offer' => ['from' => '2027-04-01', 'until' => '2027-03-31']]);

        self::assertSame(Command::FAILURE, $this->import());
        self::assertStringContainsString('schloss-ausstattung: /offer/until: before from', $this->display());
        self::assertFalse($this->venueRow('schloss-ausstattung'));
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
    private static function ausstattung(): array
    {
        return [
            'prices' => ['external_caterer_fee' => 500],
            'party' => ['has_curfew' => true, 'curfew_at' => '01:00', 'curfew_extendable' => true],
            'overnight' => ['hotel_nearby_km' => 1.5],
            'billing' => ['legal_name' => 'Schloss Beispiel AG', 'address' => "Schloss Beispiel AG\nSeestrasse 1\n8001 Zürich"],
            'offer' => ['from' => '2027-01-01', 'until' => '2027-03-31'],
            'terms' => [
                'technology' => ['microphone'], 'surroundings' => ['outdoor_apero'], 'ceremony' => ['free_ceremony_outdoor'],
                'amenity' => ['dogs_allowed', 'wedding_suite'], 'dining' => ['drinks_flat_rate'],
                'table_shape' => ['round_tables', 'long_table'], 'rules' => ['live_band', 'candles'], 'service' => ['coordinator'],
            ],
            'translations' => ['de' => ['offer' => 'Im Winter 10 % Rabatt.']],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fields(string $key): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT external_caterer_fee_rappen, curfew_extendable, hotel_nearby_km::text AS hotel_nearby_km, legal_name, billing_address, offer_from::text AS offer_from, offer_until::text AS offer_until FROM venues WHERE content_key = ?',
            [$key],
        );
        self::assertIsArray($row);

        return $row;
    }

    private function offerText(string $key): ?string
    {
        $text = $this->connection->fetchOne("SELECT offer_text FROM venue_translations WHERE venue_id = ? AND locale = 'de'", [$this->venueId($key)]);
        self::assertTrue(null === $text || \is_string($text));

        return $text;
    }

    /**
     * @return array<string, list<string>> codes by group, both sorted; without `setting`, which the lake rule
     *                                     of the region assignment (#68) fills for this Zürich venue
     */
    private function terms(string $key): array
    {
        $terms = [];
        foreach ($this->connection->fetchAllAssociative("SELECT term_group, term_code FROM venue_terms WHERE venue_id = ? AND term_group <> 'setting' ORDER BY term_group, term_code", [$this->venueId($key)]) as $row) {
            $terms[(string) $row['term_group']][] = (string) $row['term_code'];
        }

        return $terms;
    }
}
