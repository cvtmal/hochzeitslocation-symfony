<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\EventlokaleCache;
use App\Crm\EventlokaleVenueExporter;
use App\Tests\Integration\Venues\RunsContentImport;
use App\Tests\Support\Crm\CustomerSheetCsv;
use App\Tests\Support\Crm\EventlokalePayloads;
use App\Tests\Support\Media\TestImages;
use App\Venues\ContentYamlFile;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Yaml\Yaml;

/**
 * app:crm:export-eventlokale-venues on an invented crawl: every row gets a result, the exported folders
 * pass app:venues:import, and a rerun changes nothing. The site's own venue comes in through the content
 * import, as in production.
 */
final class ExportEventlokaleVenuesCommandTest extends KernelTestCase
{
    use RunsContentImport {
        setUp as private setUpImport;
    }

    private const int NEW_VENUE = 101;
    private const int LISTED = 102;
    private const int REFUSED = 103;
    private const int UNUSABLE = 104;
    private const int DOUBTFUL = 105;
    private const int SECOND_NEW = 106;

    private CommandTester $export;

    protected function setUp(): void
    {
        $this->setUpImport();
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $this->export = new CommandTester((new Application($kernel))->find('app:crm:export-eventlokale-venues'));

        // The venue the site already has, with an inquiry address the crawl repeats.
        $this->content->venue('gasthaus-listed-1a2b3c4d', ['contact' => ['inquiry_email' => 'hallo@gelistet.example.test']], 'Gasthaus Gelistet');
        self::assertSame(Command::SUCCESS, $this->import(), $this->display());

        $cache = new EventlokaleCache($this->content->path());
        $cache->writeTaxonomies(['taxonomies' => [
            'buildings' => [['id' => 1, 'name' => 'Schloss'], ['id' => 2, 'name' => 'Bauernhof, Scheune'], ['id' => 3, 'name' => 'Eventlocation']],
            'locations' => [['id' => 11, 'name' => 'Am See'], ['id' => 12, 'name' => 'In der Stadt']],
        ]]);
        $rows = [
            self::NEW_VENUE => [['main_location_name' => 'Am See', 'all_taxonomies_ids' => '1,2,11,12'], ['owner' => ['email' => 'info@neu.example.test', 'website' => 'neu.example.test']]],
            self::LISTED => [[], ['owner' => ['email' => 'Hallo@Gelistet.example.test', 'website' => null]]],
            self::REFUSED => [[], ['owner' => ['email' => 'nein@absage.example.test', 'website' => null]]],
            self::UNUSABLE => [['max_capacity' => 0], ['owner' => ['email' => 'null@kapazitaet.example.test', 'website' => null]]],
            self::DOUBTFUL => [['zip' => '3011', 'place' => 'Bern'], ['general_data' => ['full_name' => 'Gasthaus Gelistet'], 'owner' => ['email' => 'bern@zweifel.example.test', 'website' => null]]],
            self::SECOND_NEW => [['zip' => '6003', 'place' => 'Luzern', 'main_building_type_name' => 'Eventlocation', 'all_taxonomies_ids' => '3'], ['owner' => ['email' => 'info@zweite.example.test', 'website' => null]]],
        ];
        $items = [];
        foreach ($rows as $id => [$item, $detail]) {
            $items[] = EventlokalePayloads::listItem($id, ['zip' => '8001', 'place' => 'Zürich', 'main_building_type_name' => 'Schloss', 'all_taxonomies_ids' => '1', ...$item]);
            $cache->writeDetail($id, EventlokalePayloads::detail($id, array_replace_recursive(['general_data' => ['website' => null], 'owner' => ['phone' => '044 000 00 00']], $detail)));
        }
        $cache->writeIndex($items, \count($items), new \DateTimeImmutable());

        CustomerSheetCsv::write($this->content->path().'/'.EventlokaleVenueExporter::CUSTOMER_SHEET, [
            CustomerSheetCsv::row(['Company name' => 'Hof Absage', 'Contact Status' => 'Absage', 'Email' => 'nein@absage.example.test', 'Website' => '']),
            CustomerSheetCsv::row(['Company name' => 'Hof Offen', 'Contact Status' => 'keine Antwort', 'Email' => 'info@neu.example.test', 'Website' => '']),
        ]);
    }

    public function test_every_row_gets_a_result_and_the_exported_folders_import(): void
    {
        self::assertSame(Command::SUCCESS, $this->runExport(), $this->export->getDisplay());

        self::assertStringContainsString('Rows: 6. Export: 2, listed: 1, refused: 1, doubtful: 1, unusable: 1.', $this->export->getDisplay());
        self::assertStringContainsString('Folders: 2 created, 0 updated, 0 unchanged, 0 over the limit.', $this->export->getDisplay());
        // The console never holds a name or a contact value.
        self::assertStringNotContainsString('example.test', $this->export->getDisplay());
        self::assertStringNotContainsString('Musterberg', $this->export->getDisplay());

        $report = $this->report();
        self::assertSame(['export', '', ''], [$report[self::NEW_VENUE]['result'], $report[self::NEW_VENUE]['reason'], $report[self::NEW_VENUE]['venue_number']]);
        self::assertSame('testschloss-musterberg-am-see-101-el101', $report[self::NEW_VENUE]['key']);
        self::assertSame(['listed', 'same inquiry e-mail'], [$report[self::LISTED]['result'], $report[self::LISTED]['reason']]);
        self::assertSame((string) $this->connection->fetchOne("SELECT number FROM venues WHERE content_key = 'gasthaus-listed-1a2b3c4d'"), $report[self::LISTED]['venue_number']);
        self::assertSame(['refused', 'customer sheet row 2 (Absage): same e-mail'], [$report[self::REFUSED]['result'], $report[self::REFUSED]['reason']]);
        self::assertSame(['unusable', 'maximum capacity is 0 or above 50000'], [$report[self::UNUSABLE]['result'], $report[self::UNUSABLE]['reason']]);
        self::assertSame(['doubtful', 'same name in another ZIP'], [$report[self::DOUBTFUL]['result'], $report[self::DOUBTFUL]['reason']]);
        self::assertSame('export', $report[self::SECOND_NEW]['result']);

        self::assertSame([
            'name' => 'Testschloss Musterberg am See 101',
            'main_kind' => 'castle',
            'capacity' => ['min' => 10, 'max' => 150],
            'address' => ['street' => 'Musterweg 7a', 'zip' => '8001', 'town' => 'Zürich', 'canton' => 'zh'],
            'geo' => ['lat' => 47.0, 'lng' => 8.0],
            'contact' => ['phone' => '+41440000000', 'inquiry_email' => 'info@neu.example.test', 'website' => 'https://neu.example.test'],
            'terms' => ['setting' => ['lake', 'city'], 'kind' => ['farm_barn']],
            'main_terms' => ['setting' => 'lake'],
            'translations' => ['de' => ['summary' => 'Schloss & Burg in Zürich für Hochzeiten bis 150 Gäste.']],
        ], $this->venueYaml(self::NEW_VENUE));
        self::assertSame('hall', $this->venueYaml(self::SECOND_NEW)['main_kind']);

        self::assertSame(Command::SUCCESS, $this->importListings(), $this->display());
        self::assertStringContainsString('2 seen, 2 created, 0 updated, 0 unchanged, 0 failed', $this->display());
        $venue = $this->venueRow('testschloss-musterberg-am-see-101-el101');
        self::assertIsArray($venue);
        self::assertSame(['free', 'published', 'info@neu.example.test', 'castle'], [$venue['package'], $venue['status'], $venue['inquiry_email'], $venue['main_kind']]);
    }

    public function test_a_rerun_after_the_import_changes_no_byte(): void
    {
        $this->runExport();
        self::assertSame(Command::SUCCESS, $this->importListings(), $this->display());
        $before = (string) file_get_contents($this->venueFile(self::NEW_VENUE));

        // The batch's own venues are in the database now and must not count as "already listed".
        self::assertSame(Command::SUCCESS, $this->runExport(), $this->export->getDisplay());

        self::assertStringContainsString('Export: 2, listed: 1,', $this->export->getDisplay());
        self::assertStringContainsString('Folders: 0 created, 0 updated, 2 unchanged', $this->export->getDisplay());
        self::assertSame($before, file_get_contents($this->venueFile(self::NEW_VENUE)));
        self::assertSame(Command::SUCCESS, $this->importListings(), $this->display());
        self::assertStringContainsString('0 created, 0 updated, 2 unchanged', $this->display());
    }

    public function test_a_dry_run_writes_the_report_and_no_folder(): void
    {
        self::assertSame(Command::SUCCESS, $this->runExport(['--dry-run' => true]), $this->export->getDisplay());

        self::assertStringContainsString('Dry run: Rows: 6. Export: 2,', $this->export->getDisplay());
        self::assertDirectoryDoesNotExist(EventlokaleVenueExporter::listingsRoot($this->content->path()));
        self::assertCount(6, $this->report());
    }

    public function test_the_limit_caps_the_folders_by_id(): void
    {
        self::assertSame(Command::SUCCESS, $this->runExport(['--limit' => '1']), $this->export->getDisplay());

        self::assertStringContainsString('Folders: 1 created, 0 updated, 0 unchanged, 1 over the limit.', $this->export->getDisplay());
        self::assertFileExists($this->venueFile(self::NEW_VENUE));
        self::assertSame([], glob(EventlokaleVenueExporter::listingsRoot($this->content->path()).'/venues/*-el'.self::SECOND_NEW));
        self::assertStringNotContainsString('left alone', $this->export->getDisplay());
    }

    public function test_a_folder_whose_row_is_no_longer_exported_is_named_with_and_without_a_limit(): void
    {
        $this->runExport();
        // The venue of the first folder has said no since.
        CustomerSheetCsv::write($this->content->path().'/'.EventlokaleVenueExporter::CUSTOMER_SHEET, [
            CustomerSheetCsv::row(['Company name' => 'Hof Absage', 'Contact Status' => 'Absage', 'Email' => 'info@neu.example.test', 'Website' => '']),
        ]);

        foreach ([[], ['--limit' => '5']] as $options) {
            self::assertSame(Command::SUCCESS, $this->runExport($options), $this->export->getDisplay());

            self::assertStringContainsString('testschloss-musterberg-am-see-101-el101: a folder of an earlier run that this run does not export; left alone', $this->export->getDisplay());
            self::assertFileExists($this->venueFile(self::NEW_VENUE));
        }
    }

    public function test_status_unpublished_hides_the_venues_and_a_later_run_publishes_them(): void
    {
        self::assertSame(Command::SUCCESS, $this->runExport(['--status' => 'unpublished']), $this->export->getDisplay());
        self::assertSame('unpublished', $this->venueYaml(self::NEW_VENUE)['status']);
        self::assertSame(Command::SUCCESS, $this->importListings(), $this->display());
        self::assertSame('unpublished', $this->connection->fetchOne("SELECT status FROM venues WHERE content_key LIKE '%-el101'"));

        self::assertSame(Command::SUCCESS, $this->runExport(), $this->export->getDisplay());
        self::assertStringContainsString('Folders: 0 created, 2 updated, 0 unchanged', $this->export->getDisplay());
        self::assertArrayNotHasKey('status', $this->venueYaml(self::NEW_VENUE));
        self::assertSame(Command::SUCCESS, $this->importListings(), $this->display());
        self::assertSame('published', $this->connection->fetchOne("SELECT status FROM venues WHERE content_key LIKE '%-el101'"));

        self::assertSame(Command::FAILURE, $this->runExport(['--status' => 'draft']));
    }

    public function test_include_releases_a_doubtful_row_and_every_run_keeps_the_column(): void
    {
        $this->runExport();
        $file = $this->content->path().'/'.EventlokaleVenueExporter::REPORT_FILE;
        $lines = file($file, \FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);
        foreach ($lines as $i => $line) {
            if (str_starts_with($line, self::DOUBTFUL.';') || str_starts_with($line, self::REFUSED.';')) {
                $lines[$i] = $line.'yes';
            }
        }
        file_put_contents($file, implode("\r\n", $lines)."\r\n");

        self::assertSame(Command::SUCCESS, $this->runExport(), $this->export->getDisplay());

        self::assertStringContainsString('Export: 3, listed: 1, refused: 1, doubtful: 0, unusable: 1.', $this->export->getDisplay());
        $report = $this->report();
        self::assertSame(['export', 'released by include; was doubtful: same name in another ZIP', 'yes'], [$report[self::DOUBTFUL]['result'], $report[self::DOUBTFUL]['reason'], $report[self::DOUBTFUL]['include']]);
        // A refusal is not released.
        self::assertSame(['refused', 'yes'], [$report[self::REFUSED]['result'], $report[self::REFUSED]['include']]);
        self::assertFileExists($this->venueFile(self::DOUBTFUL));

        $this->runExport();
        self::assertSame('yes', $this->report()[self::DOUBTFUL]['include']);
    }

    public function test_a_folders_photos_survive_a_rerun(): void
    {
        $this->runExport();
        $file = $this->venueFile(self::NEW_VENUE);
        mkdir(\dirname($file).'/photos');
        file_put_contents(\dirname($file).'/photos/google.jpg', TestImages::jpeg(1500, 1000));
        $document = ContentYamlFile::read($file, 'key');
        self::assertNotNull($document);
        $document->photos = [(object) ['file' => 'google.jpg', 'alt' => (object) ['de' => 'Testschloss Musterberg am See 101, Zürich']]];
        ContentYamlFile::replace($file, ContentYamlFile::dump($document));
        $withPhoto = (string) file_get_contents($file);

        self::assertSame(Command::SUCCESS, $this->runExport(), $this->export->getDisplay());

        self::assertStringContainsString('Folders: 0 created, 0 updated, 2 unchanged', $this->export->getDisplay());
        self::assertSame($withPhoto, file_get_contents($file));
        self::assertFileExists(\dirname($file).'/photos/google.jpg');
        self::assertSame(Command::SUCCESS, $this->importListings(), $this->display());
        self::assertStringContainsString('Photos: +1', $this->display());
    }

    public function test_it_fails_without_the_customer_sheet_or_the_crawl(): void
    {
        unlink($this->content->path().'/'.EventlokaleVenueExporter::CUSTOMER_SHEET);
        self::assertSame(Command::FAILURE, $this->runExport());
        self::assertStringContainsString('cannot be read', $this->export->getDisplay());
        self::assertDirectoryDoesNotExist(EventlokaleVenueExporter::listingsRoot($this->content->path()));

        self::assertSame(Command::FAILURE, $this->export->execute(['path' => $this->content->path().'/nowhere']));
        self::assertStringContainsString('No venue list', $this->export->getDisplay());
    }

    /**
     * @param array<string, mixed> $options
     */
    private function runExport(array $options = []): int
    {
        return $this->export->execute(['path' => $this->content->path(), ...$options]);
    }

    private function importListings(): int
    {
        return $this->tester->execute(['path' => EventlokaleVenueExporter::listingsRoot($this->content->path())]);
    }

    private function venueFile(int $id): string
    {
        $folders = glob(EventlokaleVenueExporter::listingsRoot($this->content->path()).'/venues/*-el'.$id) ?: [];
        self::assertCount(1, $folders);

        return $folders[0].'/venue.yaml';
    }

    /**
     * @return array<string, mixed>
     */
    private function venueYaml(int $id): array
    {
        $data = Yaml::parseFile($this->venueFile($id));
        self::assertIsArray($data);

        return $data;
    }

    /**
     * @return array<int, array<string, string>> by eventlokale id
     */
    private function report(): array
    {
        $handle = fopen($this->content->path().'/'.EventlokaleVenueExporter::REPORT_FILE, 'r');
        self::assertIsResource($handle);
        self::assertSame("\u{FEFF}", fread($handle, 3));
        $header = fgetcsv($handle, null, ';', '"', '');
        self::assertSame(EventlokaleVenueExporter::HEADER, $header);
        $rows = [];
        while (false !== $fields = fgetcsv($handle, null, ';', '"', '')) {
            $row = array_combine($header, array_map(strval(...), $fields));
            $rows[(int) $row['eventlokale_id']] = $row;
        }
        fclose($handle);

        return $rows;
    }
}
