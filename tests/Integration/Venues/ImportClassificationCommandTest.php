<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\AssignVenueRegions;
use App\Venues\Command\ChangeVenueTerms;
use App\Venues\ReadModel\VenueClassificationQuery;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;

/**
 * `app:venues:import-classification` (#68, R-37) on the fictional fixture: E–H applied through the
 * audited `ChangeVenueTerms`, the other groups and Apéro-Location untouched, `lake` kept in a lake
 * region, unmatched and invalid rows listed with exit 0, a second run changing nothing. Also
 * covers `VenueClassificationQuery`. Against app_test in a rolled-back transaction.
 */
final class ImportClassificationCommandTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase {
        tearDown as private rollBack;
    }

    private const string FIXTURE = __DIR__.'/../../Fixtures/Venues/location-zuordnung.csv';

    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        $this->rollBack();
    }

    public function test_the_first_run_applies_the_sheet_and_lists_what_it_did_not(): void
    {
        $numbers = $this->fixtureVenues();

        [$status, $output] = $this->import(self::FIXTURE);

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('Rows: 6. Changed: 4, unchanged: 0, unmatched: 1, invalid: 1, conflict: 0, duplicate: 0, refused: 0. Ignored after row 8: 2.', $output);
        self::assertStringContainsString("Unmatched: 1\n  row 5: slug 'gibt-es-nicht', new URL none", $output);
        self::assertStringContainsString("Invalid, not applied: 1\n  row 6: column G: unknown value 'Am Meer'", $output);
        self::assertStringContainsString("No town (canton and town: app:venues:report-place-gaps): 3\n  row 2: #{$numbers['saal']} test-saal-am-see (Region alt: Luzern)", $output);
        self::assertStringContainsString("Am See without a lake region: 1\n  row 2: #{$numbers['saal']} test-saal-am-see", $output);

        // Row 2: F empty clears the old weitere Art, which is the new Haupt-Art (D7); first G value is the main setting.
        self::assertSame(['hall', ['kind' => [], 'setting' => ['city', 'lake*'], 'style' => ['romantic']]], $this->classification($numbers['saal']));
        self::assertSame(1, (int) $this->connection->fetchOne("SELECT count(*) FROM venue_terms x JOIN venues v ON v.id = x.venue_id WHERE v.number = ? AND x.term_group = 'infrastructure'", [$numbers['saal']]), 'the other groups stay');
        self::assertTrue((bool) $this->connection->fetchOne('SELECT apero_location FROM venues WHERE number = ?', [$numbers['saal']]));
        self::assertNotNull($this->connection->fetchOne('SELECT cms_edited_at FROM venues WHERE number = ?', [$numbers['saal']]));
        // Row 3: H empty keeps the style; the venue lies in a lake region, so `lake` stays beside G.
        self::assertSame(['farm_barn', ['kind' => ['garden_pavilion', 'restaurant'], 'setting' => ['countryside*', 'lake'], 'style' => ['rustic']]], $this->classification($numbers['hof']));
        // Row 4: matched through column O only.
        self::assertSame(['winery', ['kind' => ['restaurant'], 'setting' => ['countryside*'], 'style' => ['natural', 'rustic']]], $this->classification($numbers['weingut']));
        // Row 6: a row with a problem is not applied at all.
        self::assertSame([null, ['kind' => [], 'setting' => [], 'style' => []]], $this->classification($numbers['schloss']));
        self::assertSame([], $this->auditRows($numbers['schloss']));
        // Row 7: matched through a history slug; case, spaces, `;` and a repeated value.
        self::assertSame(['mountain_lodge', ['kind' => ['hotel', 'restaurant'], 'setting' => ['mountains*'], 'style' => ['natural']]], $this->classification($numbers['alp']));

        $audit = $this->auditRows($numbers['saal']);
        self::assertCount(1, $audit);
        self::assertSame(ChangeVenueTerms::class, $audit[0]['command']);
        self::assertSame(['changed' => ['mainKind', 'mainSetting', 'terms.kind', 'terms.setting', 'terms.style']], $audit[0]['changes']);
        self::assertSame('console', $this->connection->fetchOne("SELECT actor_type FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ?", [(string) $numbers['saal']]));
    }

    public function test_a_free_kind_stays_with_its_haupt_art_and_goes_with_it(): void
    {
        $venue = DetailVenues::inCantonOnly(slug: 'test-zirkus', name: 'Test Zirkus', cantonCode: 'zh');
        $venue->changeMainKind(VenueKind::Special);
        $this->em->flush();
        $number = $venue->number();
        $this->connection->executeStatement("UPDATE venue_translations SET custom_kind = 'Zirkuszelt' WHERE slug = 'test-zirkus'");
        $this->em->clear();
        $customKind = fn (): mixed => $this->connection->fetchOne("SELECT custom_kind FROM venue_translations WHERE slug = 'test-zirkus'");

        [$status, $output] = $this->import($this->sheet([['test-zirkus', 'Besondere Location', 'Hotel', '', '', '']]));

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('Changed: 1,', $output);
        self::assertSame('special', $this->classification($number)[0]);
        self::assertSame('Zirkuszelt', $customKind());

        $this->em->clear();
        [, $output] = $this->import($this->sheet([['test-zirkus', 'Hotel', '', '', '', '']]));
        self::assertStringContainsString('Changed: 1,', $output);

        self::assertSame('hotel', $this->classification($number)[0]);
        self::assertNull($customKind());
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $numbers = $this->fixtureVenues();
        [$first] = $this->import(self::FIXTURE);
        $this->em->clear();
        $audit = (int) $this->connection->fetchOne('SELECT count(*) FROM admin_audit_log');
        $before = $this->classification($numbers['hof']);

        [$status, $output] = $this->import(self::FIXTURE);

        self::assertSame([Command::SUCCESS, Command::SUCCESS], [$first, $status]);
        self::assertStringContainsString('Rows: 6. Changed: 0, unchanged: 4, unmatched: 1, invalid: 1,', $output);
        self::assertSame($audit, (int) $this->connection->fetchOne('SELECT count(*) FROM admin_audit_log'), 'the second run writes no audit row');
        self::assertSame($before, $this->classification($numbers['hof']));
    }

    public function test_a_dry_run_says_the_same_and_writes_nothing(): void
    {
        $numbers = $this->fixtureVenues();
        $audit = (int) $this->connection->fetchOne('SELECT count(*) FROM admin_audit_log');

        [$status, $output] = $this->import(self::FIXTURE, dryRun: true);

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('Dry run: Rows: 6. Changed: 4, unchanged: 0, unmatched: 1, invalid: 1, conflict: 0, duplicate: 0, refused: 0. Ignored after row 8: 2.', $output);
        self::assertSame($audit, (int) $this->connection->fetchOne('SELECT count(*) FROM admin_audit_log'));
        self::assertSame(['hotel', ['kind' => ['hall'], 'setting' => [], 'style' => []]], $this->classification($numbers['saal']));
        self::assertNull($this->connection->fetchOne('SELECT cms_edited_at FROM venues WHERE number = ?', [$numbers['saal']]));
    }

    public function test_a_conflict_and_a_duplicate_are_listed_and_skipped(): void
    {
        $numbers = $this->fixtureVenues();
        $file = $this->sheet([
            ['test-hof', 'Weingut', '', '', '', '/location/test-weingut'],
            ['test-weingut', 'Weingut', '', '', '', ''],
            ['test-weingut', 'Hotel', '', '', '', '/location/test-weingut'],
        ]);

        [$status, $output] = $this->import($file);

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('Rows: 3. Changed: 1, unchanged: 0, unmatched: 0, invalid: 0, conflict: 1, duplicate: 1, refused: 0.', $output);
        self::assertStringContainsString("  row 2: slug 'test-hof' is #{$numbers['hof']}, new URL 'test-weingut' is #{$numbers['weingut']}", $output);
        self::assertStringContainsString("  row 4: #{$numbers['weingut']} test-weingut, already set by row 3", $output);
        self::assertSame('winery', $this->classification($numbers['weingut'])[0]);
        self::assertNull($this->classification($numbers['hof'])[0]);
    }

    public function test_a_file_without_the_columns_fails(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'classification');
        self::assertIsString($file);
        $this->tempFiles[] = $file;
        file_put_contents($file, "Location,Slug\nTest,test\n");

        [$status, $output] = $this->import($file);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('lacks the column(s)', $output);
    }

    public function test_the_query_reads_every_group_and_the_lake_region(): void
    {
        $numbers = $this->fixtureVenues();
        $query = self::getContainer()->get(VenueClassificationQuery::class);
        self::assertInstanceOf(VenueClassificationQuery::class, $query);

        $hof = $query->forNumber($numbers['hof']);
        $saal = $query->forNumber($numbers['saal']);

        self::assertNotNull($hof);
        self::assertNotNull($saal);
        self::assertSame(['setting', 'kind', 'style', 'infrastructure', 'technology', 'surroundings'], array_keys($hof->terms));
        self::assertSame(['lake'], $hof->terms['setting']);
        self::assertSame('lake', $hof->main['setting']);
        self::assertTrue($hof->inLakeRegion);
        self::assertTrue($hof->hasTown);
        self::assertSame('test-hof', $hof->slug);
        self::assertSame($this->token($numbers['hof']), $hof->loadedAt);
        self::assertSame(['hall'], $saal->terms['kind']);
        self::assertSame('hotel', $saal->mainKind);
        self::assertTrue($saal->aperoLocation);
        self::assertTrue($saal->published);
        self::assertFalse($saal->inLakeRegion);
        self::assertFalse($saal->hasTown);
        self::assertNull($query->forNumber(999999));
    }

    /**
     * The fixture's venues (`c68-phase2-result.md`): no venue `gibt-es-nicht`, none `alte-adresse-und-co`.
     *
     * @return array{saal: int, hof: int, weingut: int, schloss: int, alp: int}
     */
    private function fixtureVenues(): array
    {
        $saal = DetailVenues::inCantonOnly(slug: 'test-saal-am-see', name: 'Test Saal am See', cantonCode: 'zh');
        $saal->changeMainKind(VenueKind::Hotel);
        VenueTermFactory::new()->term(TermGroup::Kind, 'hall')->create(['venue' => $saal]);
        VenueTermFactory::new()->term(TermGroup::Infrastructure, 'wifi')->create(['venue' => $saal]);

        $hof = VenueFactory::createOne(['status' => VenueStatus::Published, 'town' => DetailVenues::town('Kriens')]);
        VenueTranslationFactory::createOne(['venue' => $hof, 'slug' => 'test-hof']);
        VenueTermFactory::new()->term(TermGroup::Style, 'rustic')->create(['venue' => $hof]);

        $weingut = DetailVenues::inCantonOnly(slug: 'test-weingut', name: 'Test Weingut', cantonCode: 'vs');
        $schloss = DetailVenues::inCantonOnly(slug: 'test-schloss', name: 'Test Schloss', cantonCode: 'be');
        $alp = DetailVenues::inCantonOnly(slug: 'test-alp-neu', name: 'Test Alp', cantonCode: 'gr');
        $this->em->flush();

        $this->connection->executeStatement('UPDATE venues SET apero_location = TRUE WHERE number = ?', [$saal->number()]);
        $this->connection->executeStatement(
            "INSERT INTO venue_slug_history (id, venue_id, locale, slug) SELECT ?, id, 'de', 'test-alp' FROM venues WHERE number = ?",
            [EntityId::generate(), $alp->number()],
        );
        $this->dispatch(new AssignVenueRegions($hof->number())); // Kriens: vierwaldstaettersee, so `lake` by rule
        $numbers = ['saal' => $saal->number(), 'hof' => $hof->number(), 'weingut' => $weingut->number(), 'schloss' => $schloss->number(), 'alp' => $alp->number()];
        $this->em->clear();

        return $numbers;
    }

    /**
     * A sheet with the fixture's header and rows of B, E, F, G, H, O (the other columns empty).
     *
     * @param list<array{string, string, string, string, string, string}> $rows
     */
    private function sheet(array $rows): string
    {
        $header = fgets(fopen(self::FIXTURE, 'r') ?: throw new \RuntimeException('fixture'));
        self::assertIsString($header);
        $lines = [rtrim($header, "\r\n")];
        foreach ($rows as [$slug, $main, $kinds, $settings, $styles, $url]) {
            $cells = array_fill(0, 16, '');
            [$cells[0], $cells[1], $cells[4], $cells[5], $cells[6], $cells[7], $cells[14]] = ['Test', $slug, $main, $kinds, $settings, $styles, $url];
            $lines[] = implode(',', array_map(static fn (string $cell): string => '"'.str_replace('"', '""', $cell).'"', $cells));
        }
        $file = tempnam(sys_get_temp_dir(), 'classification');
        self::assertIsString($file);
        $this->tempFiles[] = $file;
        file_put_contents($file, implode("\r\n", $lines)."\r\n");

        return $file;
    }

    /**
     * @return array{int, string}
     */
    private function import(string $file, bool $dryRun = false): array
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $tester = new CommandTester((new Application($kernel))->find('app:venues:import-classification'));
        $status = $tester->execute(['file' => $file] + ($dryRun ? ['--dry-run' => true] : []));

        return [$status, $tester->getDisplay()];
    }

    /**
     * @return array{?string, array<string, list<string>>} main kind; kind, setting and style codes (`*` = main), sorted
     */
    private function classification(int $number): array
    {
        $groups = ['kind' => [], 'setting' => [], 'style' => []];
        foreach ($this->connection->fetchAllAssociative(
            "SELECT x.term_group, x.term_code || CASE WHEN x.is_main THEN '*' ELSE '' END AS code
             FROM venue_terms x JOIN venues v ON v.id = x.venue_id
             WHERE v.number = ? AND x.term_group IN ('kind', 'setting', 'style') ORDER BY 2",
            [$number],
        ) as $row) {
            $groups[(string) $row['term_group']][] = (string) $row['code'];
        }
        $mainKind = $this->connection->fetchOne('SELECT main_kind FROM venues WHERE number = ?', [$number]);

        return [false === $mainKind || null === $mainKind ? null : (string) $mainKind, $groups];
    }
}
