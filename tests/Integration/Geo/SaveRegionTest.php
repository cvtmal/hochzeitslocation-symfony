<?php

declare(strict_types=1);

namespace App\Tests\Integration\Geo;

use App\Geo\Command\SaveRegion;
use App\Geo\Exception\InvalidRegion;
use App\Geo\Exception\RegionSlugReserved;
use App\Geo\Exception\RegionSlugTaken;
use App\Geo\Repository\RegionRepository;
use App\Geo\ValueObject\RegionRule;
use App\Geo\ValueObject\RegionType;
use App\Tests\Support\Admin\RollsBackDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * SaveRegion on the bus, against the 38 seeded regions (#60).
 */
final class SaveRegionTest extends KernelTestCase
{
    use RollsBackDatabase;

    #[DataProvider('reservedSlugs')]
    public function test_a_reserved_slug_is_refused(string $slug): void
    {
        $this->refusal($this->area($slug), RegionSlugReserved::class);

        self::assertSame(0, $this->rows($slug));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function reservedSlugs(): iterable
    {
        foreach (['konto', 'merkliste', 'admin', 'ratgeber', 'api'] as $slug) {
            yield $slug => [$slug];
        }
    }

    public function test_a_new_region_is_stored_with_its_canonical_rule(): void
    {
        $rule = RegionRule::fromArray([
            'municipalities' => [261, 230, 261],
            'cantons' => ['zh', 'ag', 'zh'],
        ]);

        $id = $this->answer(new SaveRegion(null, 'limmattal', ' Limmattal ', RegionType::Area, null, 'hochzeitslocation limmattal', false, true, $rule));

        self::assertIsString($id);
        $row = $this->connection->fetchAssociative(
            'SELECT slug, name, type, parent_id, main_keyword, is_lake, stated, rule::text AS rule FROM regions WHERE id = :id',
            ['id' => $id],
        );
        self::assertIsArray($row);
        self::assertIsString($row['rule']);
        $stored = json_decode($row['rule'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($stored);
        // JSONB keeps its own key order, so the keys are compared sorted.
        ksort($stored);
        self::assertSame(['cantons' => ['ag', 'zh'], 'circles' => [], 'municipalities' => [230, 261]], $stored);
        unset($row['rule']);
        self::assertSame([
            'slug' => 'limmattal',
            'name' => 'Limmattal',
            'type' => 'area',
            'parent_id' => null,
            'main_keyword' => 'hochzeitslocation limmattal',
            'is_lake' => false,
            'stated' => true,
        ], $row);
    }

    public function test_a_taken_slug_is_refused(): void
    {
        $this->refusal($this->area('luzern'), RegionSlugTaken::class);

        self::assertSame(1, $this->rows('luzern'));
    }

    public function test_a_region_keeps_its_own_slug_on_a_change(): void
    {
        $id = $this->regionId('luzern');

        $answer = $this->answer(new SaveRegion($id, 'luzern', 'Kanton Luzern', RegionType::Hub, null, 'hochzeitslocation luzern', false, false, RegionRule::fromArray(['cantons' => ['lu']])));

        self::assertSame($id, $answer);
        self::assertSame('Kanton Luzern', $this->connection->fetchOne('SELECT name FROM regions WHERE id = :id', ['id' => $id]));
        self::assertSame(1, $this->rows('luzern'));
    }

    #[DataProvider('malformedSlugs')]
    public function test_a_malformed_slug_is_refused(string $slug): void
    {
        $this->refusal($this->area($slug), InvalidRegion::class);

        self::assertSame(0, $this->rows($slug));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedSlugs(): iterable
    {
        foreach (['Zürich', 'a--b', '-a'] as $slug) {
            yield $slug => [$slug];
        }
        yield 'a closing line feed' => ["a\n"];
        yield 'longer than the 64 characters of an audit subject' => [str_repeat('a', 65)];
    }

    public function test_a_slug_of_64_characters_is_accepted(): void
    {
        $slug = str_repeat('a', 64);
        $this->answer($this->area($slug));

        self::assertSame(1, $this->rows($slug));
    }

    public function test_a_save_writes_one_audit_row_named_by_the_slug(): void
    {
        $id = $this->answer($this->area('testregion'));
        self::assertIsString($id);
        $this->answer(new SaveRegion($id, 'testregion', 'Testregion neu', RegionType::Area, null, 'hochzeitslocation testregion', false, false, RegionRule::empty()));
        $this->refusal($this->area('admin'), RegionSlugReserved::class);

        $rows = $this->connection->fetchAllAssociative("SELECT command, subject_id, changes::text AS changes FROM admin_audit_log WHERE subject_type = 'region' ORDER BY created_at, id");
        $rows = array_map(static function (array $row): array {
            self::assertIsString($row['changes']);
            $changes = json_decode($row['changes'], true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($changes);
            ksort($changes);

            return ['command' => $row['command'], 'subject_id' => $row['subject_id'], 'changes' => $changes];
        }, $rows);

        self::assertSame([
            ['command' => SaveRegion::class, 'subject_id' => 'testregion', 'changes' => ['created' => true, 'type' => 'area']],
            ['command' => SaveRegion::class, 'subject_id' => 'testregion', 'changes' => ['created' => false, 'type' => 'area']],
        ], $rows);
    }

    public function test_a_hub_cannot_have_a_parent(): void
    {
        $refusal = $this->refusal(
            new SaveRegion(null, 'limmattal', 'Limmattal', RegionType::Hub, $this->regionId('zuerich'), 'hochzeitslocation limmattal', false, false, RegionRule::empty()),
            InvalidRegion::class,
        );

        self::assertSame(InvalidRegion::hubWithParent()->getMessage(), $refusal->getMessage());
        self::assertSame(0, $this->rows('limmattal'));
    }

    public function test_an_area_may_have_no_parent_or_an_area_as_parent(): void
    {
        $alone = $this->answer($this->area('limmattal'));
        self::assertIsString($alone);
        self::assertNull($this->connection->fetchOne('SELECT parent_id FROM regions WHERE id = :id', ['id' => $alone]));

        $zuerichsee = $this->regionId('zuerichsee');
        self::assertSame('area', $this->connection->fetchOne('SELECT type FROM regions WHERE id = :id', ['id' => $zuerichsee]));
        $below = $this->answer($this->area('goldkueste', $zuerichsee));
        self::assertIsString($below);
        self::assertSame($zuerichsee, $this->connection->fetchOne('SELECT parent_id FROM regions WHERE id = :id', ['id' => $below]));
    }

    public function test_a_change_keeps_the_aliases(): void
    {
        $rule = RegionRule::fromArray(['cantons' => ['lu', 'nw', 'ow', 'sz', 'ur', 'zg']]);
        $this->answer(new SaveRegion($this->regionId('zentralschweiz'), 'zentralschweiz', 'Zentralschweiz', RegionType::Hub, null, 'heiraten zentralschweiz', false, false, $rule));
        $this->em->clear();

        $regions = self::getContainer()->get(RegionRepository::class);
        self::assertInstanceOf(RegionRepository::class, $regions);
        $region = $regions->findOneBySlug('zentralschweiz');
        self::assertSame('heiraten zentralschweiz', $region?->mainKeyword());
        self::assertSame(['Innerschweiz'], $region->aliases());
    }

    public function test_a_parent_loop_is_refused(): void
    {
        $zuerichsee = $this->regionId('zuerichsee');
        $before = $this->connection->fetchOne('SELECT parent_id FROM regions WHERE id = :id', ['id' => $zuerichsee]);

        $refusal = $this->refusal(
            new SaveRegion($zuerichsee, 'zuerichsee', 'Zürichsee', RegionType::Area, $this->regionId('rapperswil'), 'hochzeitslocation zürichsee', true, true, RegionRule::empty()),
            InvalidRegion::class,
        );

        self::assertSame(InvalidRegion::parentLoop()->getMessage(), $refusal->getMessage());
        self::assertSame($before, $this->connection->fetchOne('SELECT parent_id FROM regions WHERE id = :id', ['id' => $zuerichsee]));
    }

    public function test_an_unknown_parent_is_refused(): void
    {
        $unknown = '019a0000-0000-7000-8000-0000000000ff';

        $refusal = $this->refusal($this->area('limmattal', $unknown), InvalidRegion::class);

        self::assertSame(InvalidRegion::unknownParent($unknown)->getMessage(), $refusal->getMessage());
        self::assertSame(0, $this->rows('limmattal'));
    }

    private function area(string $slug, ?string $parentId = null): SaveRegion
    {
        return new SaveRegion(null, $slug, 'Testregion', RegionType::Area, $parentId, 'hochzeitslocation testregion', false, false, RegionRule::empty());
    }

    private function regionId(string $slug): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM regions WHERE slug = :slug', ['slug' => $slug]);
        self::assertIsString($id);

        return $id;
    }

    private function rows(string $slug): int
    {
        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM regions WHERE slug = :slug', ['slug' => $slug]);
        self::assertIsNumeric($count);

        return (int) $count;
    }

    private function answer(object $command): mixed
    {
        return $this->bus()->dispatch($command)->last(HandledStamp::class)?->getResult();
    }

    /**
     * @template T of \Throwable
     *
     * @param class-string<T> $expected
     *
     * @return T
     */
    private function refusal(object $command, string $expected): \Throwable
    {
        try {
            $this->bus()->dispatch($command);
        } catch (HandlerFailedException $failure) {
            $refusal = $failure->getPrevious();
            self::assertInstanceOf($expected, $refusal);

            return $refusal;
        }

        self::fail('The command should have been refused.');
    }

    private function bus(): MessageBusInterface
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus;
    }
}
