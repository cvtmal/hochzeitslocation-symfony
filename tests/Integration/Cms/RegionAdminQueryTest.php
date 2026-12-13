<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\ReadModel\RegionAdminQuery;
use App\Cms\ReadModel\RegionAdminRow;
use App\Cms\ReadModel\RegionEdit;
use App\Cms\ReadModel\RegionVenue;
use App\Factory\VenueFactory;
use App\Geo\ReadModel\RegionOption;
use App\Geo\ValueObject\Canton;
use App\Geo\ValueObject\RegionType;
use App\Media\MediaPaths;
use App\Story\RegionsStory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Media\MediaFiles;
use App\Venues\ValueObject\VenueRegionSource;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * RegionAdminQuery (#76) against the 37 seeded regions (#60) and the 52 seeded landing pages (#66).
 */
final class RegionAdminQueryTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;

    private EntityManagerInterface $em;
    private Connection $connection;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        $paths = self::getContainer()->get(MediaPaths::class);
        self::assertInstanceOf(MediaPaths::class, $paths);
        MediaFiles::removeDirectory($paths->publicDirectory());
        parent::tearDown();
    }

    public function test_the_list_holds_every_region_in_tree_order(): void
    {
        $rows = $this->query()->list();

        self::assertCount(37, $rows);
        $slugs = array_map(static fn (RegionAdminRow $row): string => $row->slug, $rows);
        self::assertSame(['aargau', 'aarau', 'fricktal', 'hallwilersee', 'basel', 'baselland'], \array_slice($slugs, 0, 6));
        self::assertSame(['zuerich', 'winterthur', 'zuercher-oberland', 'zuerichsee', 'rapperswil', 'am-rhein'], \array_slice($slugs, -6));

        $seen = [];
        foreach ($rows as $row) {
            if (null === $row->parentName) {
                self::assertSame(0, $row->depth, $row->slug);
            } else {
                self::assertContains($row->parentName, $seen, $row->slug.' follows its parent');
                self::assertGreaterThan(0, $row->depth, $row->slug);
            }
            $seen[] = $row->name;
        }
        self::assertSame(10, \count(array_filter($rows, static fn (RegionAdminRow $row): bool => RegionType::Hub === $row->type)));
    }

    public function test_a_row_carries_parent_flags_venues_and_its_landing_page(): void
    {
        $this->connection->executeStatement("UPDATE regions SET updated_at = '2026-12-01 10:00:00+00' WHERE slug = 'zuerichsee'");
        $this->connection->executeStatement("DELETE FROM landing_pages WHERE slug = 'zuercher-oberland'");
        $this->regions()->build();

        $rows = $this->rowsBySlug();

        $lake = $rows['zuerichsee'];
        self::assertSame($this->regionId('zuerichsee'), $lake->id);
        self::assertSame('Zürichsee', $lake->name);
        self::assertSame(RegionType::Area, $lake->type);
        self::assertSame('Zürich', $lake->parentName);
        self::assertSame(1, $lake->depth);
        self::assertTrue($lake->isLake);
        self::assertTrue($lake->stated);
        self::assertSame($this->pageId('zuerichsee'), $lake->landingPageId);
        self::assertSame('2026-12-01T10:00:00+00:00', $lake->updatedAt->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));

        self::assertSame(2, $rows['rapperswil']->depth);
        self::assertSame('Zürichsee', $rows['rapperswil']->parentName);
        self::assertNull($rows['zuercher-oberland']->landingPageId);
        self::assertSame(1, $rows['luzern']->venueCount);
        self::assertSame(1, $rows['vierwaldstaettersee']->venueCount);
        self::assertSame(0, $rows['wallis']->venueCount);
    }

    public function test_by_id_loads_every_value_and_the_decoded_rule(): void
    {
        $region = $this->query()->byId($this->regionId('luzern'));

        self::assertInstanceOf(RegionEdit::class, $region);
        self::assertSame('luzern', $region->slug);
        self::assertSame('Luzern', $region->name);
        self::assertSame(RegionType::Area, $region->type);
        self::assertSame($this->regionId('vierwaldstaettersee'), $region->parentId);
        self::assertFalse($region->isLake);
        self::assertFalse($region->stated);
        self::assertSame($this->pageId('luzern'), $region->landingPageId);
        self::assertSame(['cantons' => ['lu'], 'circles' => [], 'municipalities' => []], self::sorted($region->rule->toArray()));
        self::assertNotSame('', $region->mainKeyword);

        $zurich = $this->query()->byId($this->regionId('zuerich'));
        self::assertInstanceOf(RegionEdit::class, $zurich);
        self::assertSame([Canton::ZH->value], $zurich->rule->cantons);
        self::assertNull($zurich->parentId);

        $lake = $this->query()->byId($this->regionId('vierwaldstaettersee'));
        self::assertInstanceOf(RegionEdit::class, $lake);
        // assertEquals: JSONB keeps its own key order inside the circles too.
        self::assertEquals($this->storedRule('vierwaldstaettersee'), $lake->rule->toArray());
        self::assertNotSame([], $lake->rule->circles);
        self::assertNotSame([], $lake->rule->municipalities);
    }

    public function test_by_id_is_null_for_an_unknown_or_malformed_id(): void
    {
        self::assertNull($this->query()->byId('019a0000-0000-7000-8000-0000000000ff'));
        self::assertNull($this->query()->byId('luzern'));
    }

    public function test_the_venues_of_a_region_carry_number_name_source_and_primary(): void
    {
        $this->regions()->build();

        $venues = $this->query()->venues($this->regionId('luzern'));

        self::assertCount(1, $venues);
        self::assertInstanceOf(RegionVenue::class, $venues[0]);
        self::assertSame('Festsaal Sonnenberg', $venues[0]->name);
        self::assertSame($this->kriensNumber(), $venues[0]->number);
        self::assertSame(VenueRegionSource::Rule, $venues[0]->source);
        self::assertTrue($venues[0]->isPrimary);

        $lake = $this->query()->venues($this->regionId('vierwaldstaettersee'));
        self::assertCount(1, $lake);
        self::assertFalse($lake[0]->isPrimary);

        self::assertSame([], $this->query()->venues($this->regionId('wallis')));
        self::assertSame([], $this->query()->venues('luzern'));
    }

    public function test_the_venues_are_ordered_by_name(): void
    {
        $this->regions()->build();
        foreach (['Zur alten Mühle', 'Alpenblick'] as $name) {
            $venue = VenueFactory::createOne(['name' => $name]);
            $this->connection->executeStatement(
                "INSERT INTO venue_regions (venue_id, region_id, source) SELECT :venue, id, 'stated' FROM regions WHERE slug = 'luzern'",
                ['venue' => $venue->id()],
            );
        }

        $venues = $this->query()->venues($this->regionId('luzern'));

        self::assertSame(['Alpenblick', 'Festsaal Sonnenberg', 'Zur alten Mühle'], array_map(static fn (RegionVenue $venue): string => $venue->name, $venues));
        self::assertSame(VenueRegionSource::Stated, $venues[0]->source);
    }

    public function test_parent_choices_leave_out_the_region_and_the_regions_below_it(): void
    {
        $all = $this->slugs($this->query()->parentChoices(null));
        self::assertCount(37, $all);
        self::assertSame('aarau', $all[0]);

        $choices = $this->slugs($this->query()->parentChoices($this->regionId('zuerich')));
        self::assertCount(32, $choices);
        foreach (['zuerich', 'winterthur', 'zuercher-oberland', 'zuerichsee', 'rapperswil'] as $below) {
            self::assertNotContains($below, $choices);
        }
        self::assertContains('bern', $choices);

        self::assertCount(37, $this->query()->parentChoices('no-uuid'));
    }

    /**
     * @param list<RegionOption> $options
     *
     * @return list<string>
     */
    private function slugs(array $options): array
    {
        return array_map(static fn (RegionOption $option): string => $option->slug, $options);
    }

    /**
     * @return array<string, RegionAdminRow>
     */
    private function rowsBySlug(): array
    {
        $rows = [];
        foreach ($this->query()->list() as $row) {
            $rows[$row->slug] = $row;
        }

        return $rows;
    }

    /**
     * @param array<mixed> $rule
     *
     * @return array<mixed> the rule with its keys sorted, as JSONB keeps its own key order
     */
    private static function sorted(array $rule): array
    {
        ksort($rule);

        return $rule;
    }

    /**
     * @return array<mixed>
     */
    private function storedRule(string $slug): array
    {
        $rule = json_decode((string) $this->connection->fetchOne('SELECT rule FROM regions WHERE slug = :slug', ['slug' => $slug]), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($rule);

        return $rule;
    }

    private function regionId(string $slug): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM regions WHERE slug = :slug', ['slug' => $slug]);
        self::assertIsString($id);

        return $id;
    }

    private function pageId(string $slug): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM landing_pages WHERE slug = :slug', ['slug' => $slug]);
        self::assertIsString($id);

        return $id;
    }

    private function kriensNumber(): int
    {
        $number = $this->connection->fetchOne("SELECT v.number FROM venues v JOIN venue_translations t ON t.venue_id = v.id AND t.locale = 'de' WHERE t.slug = :slug", ['slug' => RegionsStory::KRIENS_SLUG]);
        self::assertIsNumeric($number);

        return (int) $number;
    }

    private function regions(): RegionsStory
    {
        // From the container, so the constructor arguments are autowired.
        $story = self::getContainer()->get(RegionsStory::class);
        self::assertInstanceOf(RegionsStory::class, $story);

        return $story;
    }

    private function query(): RegionAdminQuery
    {
        $query = self::getContainer()->get(RegionAdminQuery::class);
        self::assertInstanceOf(RegionAdminQuery::class, $query);

        return $query;
    }
}
