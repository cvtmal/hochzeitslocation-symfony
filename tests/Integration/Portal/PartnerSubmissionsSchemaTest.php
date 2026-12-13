<?php

declare(strict_types=1);

namespace App\Tests\Integration\Portal;

use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The third validation layer of `partner_submissions` (#84), without the PHP above it.
 */
final class PartnerSubmissionsSchemaTest extends KernelTestCase
{
    use RollsBackDatabase;

    public function test_a_location_and_a_service_are_stored(): void
    {
        $this->insert(['category' => 'location', 'venue_kind' => 'castle']);
        $this->insert(['category' => 'fotograf']);

        self::assertSame(2, (int) $this->connection->fetchOne('SELECT count(*) FROM partner_submissions'));
    }

    public function test_a_location_without_a_kind_is_refused(): void
    {
        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/chk_partner_submissions_venue_kind_pair/');

        $this->insert(['category' => 'location']);
    }

    public function test_a_service_with_a_kind_is_refused(): void
    {
        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/chk_partner_submissions_venue_kind_pair/');

        $this->insert(['category' => 'catering', 'venue_kind' => 'hotel']);
    }

    public function test_an_unknown_category_is_refused(): void
    {
        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/chk_partner_submissions_category/');

        $this->insert(['category' => 'konditorei']);
    }

    public function test_an_unknown_status_is_refused(): void
    {
        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/chk_partner_submissions_status/');

        $this->insert(['status' => 'accepted']);
    }

    public function test_an_unknown_link_state_is_refused(): void
    {
        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/chk_partner_submissions_link_state/');

        $this->insert(['link_state' => 'broken']);
    }

    public function test_an_unknown_logo_extension_is_refused(): void
    {
        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/chk_partner_submissions_logo_extension/');

        $this->insert(['logo_extension' => 'svg']);
    }

    public function test_deleting_the_region_keeps_the_partner_without_one(): void
    {
        $regionId = EntityId::generate();
        $this->connection->insert('regions', [
            'id' => $regionId,
            'slug' => 'partner-test-region',
            'name' => 'Partner-Testregion',
            'type' => 'hub',
            'main_keyword' => 'hochzeitslocation partner-testregion',
            'rule' => '{"cantons":[],"municipalities":[],"circles":[]}',
        ]);
        $id = $this->insert(['region_id' => $regionId]);

        $this->connection->delete('regions', ['id' => $regionId]);

        self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM partner_submissions WHERE id = ?', [$id]));
        self::assertNull($this->connection->fetchOne('SELECT region_id FROM partner_submissions WHERE id = ?', [$id]));
    }

    /**
     * @param array<string, string> $values
     */
    private function insert(array $values): string
    {
        $id = EntityId::generate();
        $this->connection->insert('partner_submissions', $values + [
            'id' => $id,
            'name' => 'Blumen Muster',
            'website' => 'https://blumen-muster.ch',
            'email' => 'hallo@blumen-muster.ch',
            'category' => 'floristik',
            'logo' => '{"width":400,"height":200,"dominantColor":"#aabbcc","variants":{"widths":[400],"formats":["jpg"]}}',
            'logo_extension' => 'png',
            'submitted_at' => '2026-12-13 10:00:00+00',
        ]);

        return $id;
    }
}
