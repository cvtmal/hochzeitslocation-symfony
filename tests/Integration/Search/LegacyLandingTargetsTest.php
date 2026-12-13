<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use App\Search\LegacyLandingTargets;
use App\Venues\ValueObject\VenueKind;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The tables behind v1's landing redirects (#66, research D15) against the seeded `landing_pages`
 * and `cantons`, so a renamed page or a new canton cannot leave an old URL without its target.
 */
final class LegacyLandingTargetsTest extends KernelTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
    }

    public function test_every_target_slug_is_a_landing_page(): void
    {
        $targets = array_values(array_unique([...LegacyLandingTargets::CANTON_REGION, ...LegacyLandingTargets::KIND_PAGE]));

        /** @var list<string> $known */
        $known = $this->connection->fetchFirstColumn('SELECT slug FROM landing_pages WHERE slug IN (?)', [$targets], [ArrayParameterType::STRING]);

        self::assertSame([], array_values(array_diff($targets, $known)));
    }

    public function test_every_canton_is_in_exactly_one_canton_table(): void
    {
        /** @var list<string> $cantons */
        $cantons = $this->connection->fetchFirstColumn('SELECT slug FROM cantons ORDER BY slug');
        $mapped = [...array_keys(LegacyLandingTargets::CANTON_REGION), ...array_keys(LegacyLandingTargets::CANTON_FILTER)];
        sort($mapped);

        self::assertCount(27, $cantons);
        self::assertSame($cantons, $mapped);
        self::assertSame([], array_intersect_key(LegacyLandingTargets::CANTON_REGION, LegacyLandingTargets::CANTON_FILTER));
    }

    public function test_a_filtered_canton_names_its_own_code(): void
    {
        foreach (LegacyLandingTargets::CANTON_FILTER as $slug => $code) {
            self::assertSame($slug, $this->connection->fetchOne('SELECT slug FROM cantons WHERE code = ?', [$code]));
        }
    }

    public function test_every_kind_has_an_old_slug_and_every_kind_value_is_a_kind(): void
    {
        $kinds = array_map(static fn (VenueKind $kind): string => $kind->value, VenueKind::cases());

        self::assertSame([], array_values(array_diff($kinds, LegacyLandingTargets::KIND_SLUGS)));
        self::assertSame([], array_values(array_diff(LegacyLandingTargets::KIND_SLUGS, $kinds)));
        self::assertSame([], array_values(array_diff(array_keys(LegacyLandingTargets::KIND_PAGE), $kinds)));
    }

    public function test_no_kind_slug_is_a_canton_slug(): void
    {
        $cantons = [...LegacyLandingTargets::CANTON_REGION, ...LegacyLandingTargets::CANTON_FILTER];

        self::assertSame([], array_intersect_key(LegacyLandingTargets::KIND_SLUGS, $cantons));
    }
}
