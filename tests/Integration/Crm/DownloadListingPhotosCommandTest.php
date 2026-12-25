<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\EventlokaleVenueExporter;
use App\Crm\ListingPhotoDownloader;
use App\Tests\Integration\Venues\RunsContentImport;
use App\Tests\Support\Content\ContentFolder;
use App\Tests\Support\Crm\ListingPhotoResponses;
use App\Tests\Support\Http\WixImageResponses;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Yaml\Yaml;

/**
 * app:crm:download-listing-photos on invented listing folders, with Google and the vision model answered
 * by the test transport: which candidate wins, when a venue stays without a photo, what a rerun asks for,
 * `reject`, `--remove`, and that the import publishes the picture.
 */
final class DownloadListingPhotosCommandTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use RunsContentImport {
        setUp as private setUpImport;
    }

    private const string KEY = 'schloss-erfunden-el901';
    private const string PLACE = 'ChIJTESTPLACE0000901';
    private const string OTHER_KEY = 'gasthof-ohne-el902';

    private CommandTester $command;
    private ContentFolder $listings;
    private WixImageResponses $transport;

    protected function setUp(): void
    {
        $this->setUpImport();
        self::mockTime('2026-12-25 12:00:00');
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $this->command = new CommandTester((new Application($kernel))->find('app:crm:download-listing-photos'));
        $transport = self::getContainer()->get(WixImageResponses::class);
        self::assertInstanceOf(WixImageResponses::class, $transport);
        $this->transport = $transport;

        $this->listings = new ContentFolder(EventlokaleVenueExporter::listingsRoot($this->content->path()));
        $this->listings->venue(self::KEY, ['main_kind' => 'castle'], 'Schloss Erfunden');
        $this->listings->venue(self::OTHER_KEY, [], 'Gasthof Ohne');
        self::assertSame(Command::SUCCESS, $this->importListings(), $this->display());
        $this->connection->executeStatement('UPDATE venues SET google_place_id = ? WHERE content_key = ?', [self::PLACE, self::KEY]);
    }

    public function test_the_first_good_hall_wins_and_no_later_candidate_is_checked(): void
    {
        ListingPhotoResponses::place($this->transport, self::PLACE, [ListingPhotoResponses::photo(self::PLACE, 0), ListingPhotoResponses::photo(self::PLACE, 1), ListingPhotoResponses::photo(self::PLACE, 2)]);
        ListingPhotoResponses::judgements($this->transport, ['food_drink', false, 5], ['hall', true, 4], ['exterior', true, 5]);

        self::assertSame(Command::SUCCESS, $this->run_(), $this->command->getDisplay());

        self::assertStringContainsString('1  photo', $this->command->getDisplay());
        self::assertStringContainsString('1  no place ID', $this->command->getDisplay());
        self::assertStringContainsString('Requests: 1 place details, 3 photo downloads, 2 picture checks.', $this->command->getDisplay());
        // Counts only: no place ID, author or address on the console.
        self::assertStringNotContainsString(self::PLACE, $this->command->getDisplay());
        self::assertStringNotContainsString('Fotografin', $this->command->getDisplay());

        self::assertSame([['file' => 'google.jpg', 'alt' => ['de' => 'Schloss Erfunden, Zürich']]], $this->yaml(self::KEY)['photos']);
        $size = getimagesize($this->listings->folder(self::KEY).'/photos/google.jpg');
        self::assertIsArray($size);
        self::assertSame([1500, 1000], [$size[0], $size[1]]);
        self::assertArrayNotHasKey('photos', $this->yaml(self::OTHER_KEY));

        $report = $this->report();
        self::assertSame(['photo', 'hall', '4', 'Erfundene Fotografin 1', 'https://maps.example.test/photo/1', self::PLACE], [$report[self::KEY]['result'], $report[self::KEY]['subject'], $report[self::KEY]['quality'], $report[self::KEY]['author'], $report[self::KEY]['source_link'], $report[self::KEY]['place_id']]);
        self::assertSame('no place ID', $report[self::OTHER_KEY]['result']);
        $sheet = (string) file_get_contents($this->content->path().'/'.ListingPhotoDownloader::SHEET_FILE);
        self::assertStringContainsString('listing-photos/'.self::KEY.'/1.jpg', $sheet);
        self::assertStringContainsString('../eventlokale-listings/venues/'.self::KEY.'/photos/google.jpg', $sheet);
        self::assertStringContainsString('Gasthof Ohne', $sheet);

        // The import publishes it like any other venue photo, and the site never asks Google for it.
        self::assertSame(Command::SUCCESS, $this->importListings(), $this->display());
        self::assertStringContainsString('Photos: +1', $this->display());
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM venue_photos p JOIN venues v ON v.id = p.venue_id WHERE v.content_key = ?', [self::KEY]));
    }

    public function test_without_a_first_choice_the_best_usable_candidate_wins(): void
    {
        ListingPhotoResponses::place($this->transport, self::PLACE, [ListingPhotoResponses::photo(self::PLACE, 0), ListingPhotoResponses::photo(self::PLACE, 1), ListingPhotoResponses::photo(self::PLACE, 2), ListingPhotoResponses::photo(self::PLACE, 3)]);
        ListingPhotoResponses::judgements($this->transport, ['grounds', true, 3], ['hall', true, 3], ['exterior', true, 3], ['grounds', true, 4]);

        self::assertSame(Command::SUCCESS, $this->run_(), $this->command->getDisplay());

        self::assertStringContainsString('4 picture checks', $this->command->getDisplay());
        self::assertSame(['photo', 'grounds', '4'], [$this->report()[self::KEY]['result'], $this->report()[self::KEY]['subject'], $this->report()[self::KEY]['quality']]);
    }

    public function test_nothing_suitable_means_no_photo(): void
    {
        ListingPhotoResponses::place($this->transport, self::PLACE, [ListingPhotoResponses::photo(self::PLACE, 0), ListingPhotoResponses::photo(self::PLACE, 1)]);
        ListingPhotoResponses::judgements($this->transport, ['food_drink', true, 5], ['hall', true, 2]);

        self::assertSame(Command::SUCCESS, $this->run_(), $this->command->getDisplay());

        self::assertStringContainsString('1  none: no candidate shows the location well enough', $this->command->getDisplay());
        self::assertArrayNotHasKey('photos', $this->yaml(self::KEY));
        self::assertFileDoesNotExist($this->listings->folder(self::KEY).'/photos/google.jpg');
        self::assertSame('1: food_drink 5; 2: hall 2', $this->report()[self::KEY]['reason']);
    }

    public function test_a_place_without_a_fitting_photo_asks_the_model_nothing(): void
    {
        ListingPhotoResponses::place($this->transport, self::PLACE, [ListingPhotoResponses::photo(self::PLACE, 0, 1000, 1500)]);

        self::assertSame(Command::SUCCESS, $this->run_(), $this->command->getDisplay());

        self::assertStringContainsString('1  none: Google has no landscape photo', $this->command->getDisplay());
        self::assertStringContainsString('Requests: 1 place details, 0 photo downloads, 0 picture checks.', $this->command->getDisplay());
    }

    public function test_a_check_without_an_answer_means_no_photo_and_the_next_run_asks_again(): void
    {
        ListingPhotoResponses::place($this->transport, self::PLACE, [ListingPhotoResponses::photo(self::PLACE, 0), ListingPhotoResponses::photo(self::PLACE, 1)]);
        ListingPhotoResponses::judgements($this->transport, ['food_drink', false, 4], ListingPhotoResponses::message('kein JSON'), ['exterior', true, 5]);

        self::assertSame(Command::FAILURE, $this->run_());

        self::assertStringContainsString('1  failed: picture check gave no answer', $this->command->getDisplay());
        self::assertArrayNotHasKey('photos', $this->yaml(self::KEY));

        // The rerun pays for nothing twice: no details, no download, and only the missing check.
        self::assertSame(Command::SUCCESS, $this->run_(), $this->command->getDisplay());
        self::assertStringContainsString('Requests: 0 place details, 0 photo downloads, 1 picture checks.', $this->command->getDisplay());
        self::assertSame(['photo', 'exterior', '5'], [$this->report()[self::KEY]['result'], $this->report()[self::KEY]['subject'], $this->report()[self::KEY]['quality']]);
    }

    public function test_a_rerun_makes_no_request_and_changes_no_byte(): void
    {
        ListingPhotoResponses::place($this->transport, self::PLACE, [ListingPhotoResponses::photo(self::PLACE, 0)]);
        ListingPhotoResponses::judgements($this->transport, ['exterior', true, 4]);
        $this->run_();
        $requests = \count($this->transport->requested());
        $photo = (string) file_get_contents($this->listings->folder(self::KEY).'/photos/google.jpg');
        $yaml = (string) file_get_contents($this->listings->folder(self::KEY).'/venue.yaml');

        self::assertSame(Command::SUCCESS, $this->run_(), $this->command->getDisplay());

        self::assertCount($requests, $this->transport->requested());
        self::assertStringContainsString('1  kept: has its photo', $this->command->getDisplay());
        self::assertSame($photo, file_get_contents($this->listings->folder(self::KEY).'/photos/google.jpg'));
        self::assertSame($yaml, file_get_contents($this->listings->folder(self::KEY).'/venue.yaml'));
        self::assertSame(['kept: has its photo', 'exterior', 'Erfundene Fotografin 0'], [$this->report()[self::KEY]['result'], $this->report()[self::KEY]['subject'], $this->report()[self::KEY]['author']]);

        // --relook writes the same picture again from the cached original, without a request.
        file_put_contents($this->listings->folder(self::KEY).'/photos/google.jpg', 'alt');
        self::assertSame(Command::SUCCESS, $this->run_(['--relook' => true]), $this->command->getDisplay());
        self::assertStringContainsString('Look applied: 1 pictures written again from the cache.', $this->command->getDisplay());
        self::assertSame($photo, file_get_contents($this->listings->folder(self::KEY).'/photos/google.jpg'));
        self::assertCount($requests, $this->transport->requested());
    }

    public function test_reject_takes_the_next_usable_candidate_and_then_none(): void
    {
        ListingPhotoResponses::place($this->transport, self::PLACE, [ListingPhotoResponses::photo(self::PLACE, 0), ListingPhotoResponses::photo(self::PLACE, 1)]);
        ListingPhotoResponses::judgements($this->transport, ['exterior', true, 4], ['hall', true, 3]);
        $this->run_();
        self::assertSame('exterior', $this->report()[self::KEY]['subject']);

        $this->reject(self::KEY);
        $staleReport = (string) file_get_contents($this->content->path().'/'.ListingPhotoDownloader::REPORT_FILE);
        self::assertSame(Command::SUCCESS, $this->run_(), $this->command->getDisplay());

        self::assertStringContainsString('Requests: 0 place details, 0 photo downloads, 1 picture checks.', $this->command->getDisplay());
        self::assertSame(['photo', '1', 'hall', '3', 'Erfundene Fotografin 1', ''], [$this->report()[self::KEY]['result'], $this->report()[self::KEY]['candidate'], $this->report()[self::KEY]['subject'], $this->report()[self::KEY]['quality'], $this->report()[self::KEY]['author'], $this->report()[self::KEY]['reject']]);

        // A run that stopped before it wrote its report leaves the old one: its reject names the first
        // candidate, so it must not take the second picture away.
        file_put_contents($this->content->path().'/'.ListingPhotoDownloader::REPORT_FILE, $staleReport);
        self::assertSame(Command::SUCCESS, $this->run_(), $this->command->getDisplay());
        self::assertSame(['kept: has its photo', '1', 'hall'], [$this->report()[self::KEY]['result'], $this->report()[self::KEY]['candidate'], $this->report()[self::KEY]['subject']]);

        $this->reject(self::KEY);
        self::assertSame(Command::SUCCESS, $this->run_(), $this->command->getDisplay());

        self::assertStringContainsString('1  none: no candidate shows the location well enough', $this->command->getDisplay());
        self::assertArrayNotHasKey('photos', $this->yaml(self::KEY));
        self::assertFileDoesNotExist($this->listings->folder(self::KEY).'/photos/google.jpg');
        self::assertSame('1: exterior 4 (rejected); 2: hall 3 (rejected)', $this->report()[self::KEY]['reason']);
    }

    public function test_failed_place_details_and_failed_downloads_are_failures_that_a_rerun_repairs(): void
    {
        $this->transport->url(ListingPhotoResponses::detailsUrl(self::PLACE), new MockResponse('', ['http_code' => 500]));
        self::assertSame(Command::FAILURE, $this->run_());
        self::assertStringContainsString('1  failed: place details', $this->command->getDisplay());

        ListingPhotoResponses::place($this->transport, self::PLACE, [ListingPhotoResponses::photo(self::PLACE, 0)]);
        $this->transport->url(ListingPhotoResponses::IMAGE_HOST.self::PLACE.'-0', new MockResponse('', ['http_code' => 500]));
        self::assertSame(Command::FAILURE, $this->run_());
        self::assertStringContainsString('1  failed: no candidate could be downloaded', $this->command->getDisplay());

        ListingPhotoResponses::image($this->transport, self::PLACE, 0, ListingPhotoResponses::jpeg());
        ListingPhotoResponses::judgements($this->transport, ['exterior', true, 4]);
        self::assertSame(Command::SUCCESS, $this->run_(), $this->command->getDisplay());
        // Nothing was downloaded yet, so the free details call runs again: Google's photo names expire.
        self::assertStringContainsString('Requests: 1 place details, 1 photo downloads, 1 picture checks.', $this->command->getDisplay());
        self::assertStringContainsString('1  photo', $this->command->getDisplay());
    }

    public function test_remove_drops_the_google_photo_and_the_import_takes_it_off_the_site(): void
    {
        ListingPhotoResponses::place($this->transport, self::PLACE, [ListingPhotoResponses::photo(self::PLACE, 0)]);
        ListingPhotoResponses::judgements($this->transport, ['exterior', true, 4]);
        $this->run_();
        self::assertSame(Command::SUCCESS, $this->importListings(), $this->display());

        self::assertSame(Command::SUCCESS, $this->run_(['--remove' => true, '--dry-run' => true]));
        self::assertStringContainsString('Dry run: 1 folders had a Google photo.', $this->command->getDisplay());
        self::assertFileExists($this->listings->folder(self::KEY).'/photos/google.jpg');

        self::assertSame(Command::SUCCESS, $this->run_(['--remove' => true]));

        self::assertStringContainsString('Removed: 1 folders had a Google photo.', $this->command->getDisplay());
        self::assertArrayNotHasKey('photos', $this->yaml(self::KEY));
        self::assertFileDoesNotExist($this->listings->folder(self::KEY).'/photos/google.jpg');
        self::assertSame(Command::SUCCESS, $this->importListings(), $this->display());
        self::assertStringContainsString('Photos: +0 −1', $this->display());
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM venue_photos p JOIN venues v ON v.id = p.venue_id WHERE v.content_key = ?', [self::KEY]));
    }

    public function test_a_dry_run_and_the_limit_ask_nothing_they_should_not(): void
    {
        self::assertSame(Command::SUCCESS, $this->run_(['--dry-run' => true]), $this->command->getDisplay());
        self::assertStringContainsString('1  would ask', $this->command->getDisplay());
        self::assertSame([], $this->transport->requested());
        self::assertFileDoesNotExist($this->content->path().'/'.ListingPhotoDownloader::REPORT_FILE);

        self::assertSame(Command::SUCCESS, $this->run_(['--limit' => '0']), $this->command->getDisplay());
        self::assertStringContainsString('1  over the limit, not asked', $this->command->getDisplay());
        self::assertSame([], $this->transport->requested());

        self::assertSame(Command::FAILURE, $this->run_(['--remove' => true, '--limit' => '1']));
        self::assertSame(Command::FAILURE, $this->run_(['--relook' => true, '--remove' => true]));
    }

    public function test_a_venue_the_cache_settles_does_not_use_up_the_limit(): void
    {
        ListingPhotoResponses::place($this->transport, self::PLACE, [ListingPhotoResponses::photo(self::PLACE, 0)]);
        ListingPhotoResponses::judgements($this->transport, ['food_drink', false, 5]);
        $this->run_();
        $requests = \count($this->transport->requested());

        self::assertSame(Command::SUCCESS, $this->run_(['--limit' => '0']), $this->command->getDisplay());

        self::assertStringContainsString('1  none: no candidate shows the location well enough', $this->command->getDisplay());
        self::assertStringNotContainsString('over the limit', $this->command->getDisplay());
        self::assertCount($requests, $this->transport->requested());
        self::assertSame(Command::SUCCESS, $this->run_(['--dry-run' => true]), $this->command->getDisplay());
        self::assertStringContainsString('1  would use the cache', $this->command->getDisplay());
    }

    public function test_without_the_model_it_waits_for_verdict_files_one_candidate_at_a_time(): void
    {
        ListingPhotoResponses::place($this->transport, self::PLACE, [ListingPhotoResponses::photo(self::PLACE, 0), ListingPhotoResponses::photo(self::PLACE, 1)]);
        $cache = $this->content->path().'/'.ListingPhotoDownloader::CACHE.'/'.self::KEY;

        self::assertSame(Command::SUCCESS, $this->run_(['--no-model' => true]), $this->command->getDisplay());

        self::assertStringContainsString('1  waiting: a preview is ready for the picture check', $this->command->getDisplay());
        self::assertStringContainsString('Requests: 1 place details, 2 photo downloads, 0 picture checks.', $this->command->getDisplay());
        $size = getimagesize($cache.'/0.preview.jpg');
        self::assertIsArray($size);
        self::assertSame([1024, 682], [$size[0], $size[1]]);
        self::assertFileDoesNotExist($cache.'/1.preview.jpg');
        self::assertArrayNotHasKey('photos', $this->yaml(self::KEY));

        // A verdict outside the schema is ignored; a valid one that does not end the search asks for the next.
        file_put_contents($cache.'/0.verdict.json', '{"subject":"castle","suitable":true,"quality":9,"reason":"x"}');
        $this->run_(['--no-model' => true]);
        self::assertFileDoesNotExist($cache.'/1.preview.jpg');
        file_put_contents($cache.'/0.verdict.json', '{"subject":"food_drink","suitable":false,"quality":4,"reason":"Ein Teller."}');
        self::assertSame(Command::SUCCESS, $this->run_(['--no-model' => true]), $this->command->getDisplay());
        self::assertFileExists($cache.'/1.preview.jpg');
        self::assertStringContainsString('1  waiting', $this->command->getDisplay());

        file_put_contents($cache.'/1.verdict.json', '{"subject":"exterior","suitable":true,"quality":4,"reason":"Das Haus von aussen."}');
        self::assertSame(Command::SUCCESS, $this->run_(['--no-model' => true]), $this->command->getDisplay());

        self::assertStringContainsString('1  photo', $this->command->getDisplay());
        self::assertSame(['photo', '1', 'exterior', '4', 'Das Haus von aussen.'], [$this->report()[self::KEY]['result'], $this->report()[self::KEY]['candidate'], $this->report()[self::KEY]['subject'], $this->report()[self::KEY]['quality'], $this->report()[self::KEY]['reason']]);
        self::assertNotContains(ListingPhotoResponses::JUDGE_URL, $this->transport->requested());
    }

    public function test_another_place_id_starts_again_with_the_new_place(): void
    {
        ListingPhotoResponses::place($this->transport, self::PLACE, [ListingPhotoResponses::photo(self::PLACE, 0)]);
        ListingPhotoResponses::judgements($this->transport, ['exterior', true, 4], ['hall', true, 5]);
        $this->run_();
        $other = 'ChIJTESTPLACE0000999';
        $this->connection->executeStatement('UPDATE venues SET google_place_id = ? WHERE content_key = ?', [$other, self::KEY]);
        ListingPhotoResponses::place($this->transport, $other, [ListingPhotoResponses::photo($other, 0)]);

        self::assertSame(Command::SUCCESS, $this->run_(), $this->command->getDisplay());

        self::assertStringContainsString('Requests: 1 place details, 1 photo downloads, 1 picture checks.', $this->command->getDisplay());
        self::assertSame(['photo', 'hall', $other], [$this->report()[self::KEY]['result'], $this->report()[self::KEY]['subject'], $this->report()[self::KEY]['place_id']]);
    }

    public function test_candidates_whose_downloads_all_failed_are_asked_for_again(): void
    {
        ListingPhotoResponses::place($this->transport, self::PLACE, [ListingPhotoResponses::photo(self::PLACE, 0)]);
        $this->transport->url(ListingPhotoResponses::mediaUrl(self::PLACE, 0), new MockResponse('', ['http_code' => 400]));
        self::assertSame(Command::FAILURE, $this->run_());

        // The names have expired by the next run: Google lists the photo under a new one.
        ListingPhotoResponses::place($this->transport, self::PLACE, [ListingPhotoResponses::photo(self::PLACE, 7)]);
        ListingPhotoResponses::image($this->transport, self::PLACE, 7, ListingPhotoResponses::jpeg());
        ListingPhotoResponses::judgements($this->transport, ['exterior', true, 4]);

        self::assertSame(Command::SUCCESS, $this->run_(), $this->command->getDisplay());
        self::assertStringContainsString('Requests: 1 place details, 1 photo downloads, 1 picture checks.', $this->command->getDisplay());
        self::assertStringContainsString('1  photo', $this->command->getDisplay());
    }

    /**
     * @param array<string, mixed> $options
     */
    private function run_(array $options = []): int
    {
        return $this->command->execute(['path' => $this->content->path(), ...$options]);
    }

    private function importListings(): int
    {
        return $this->tester->execute(['path' => $this->listings->path()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function yaml(string $key): array
    {
        $data = Yaml::parseFile($this->listings->folder($key).'/venue.yaml');
        self::assertIsArray($data);

        return $data;
    }

    private function reject(string $key): void
    {
        $file = $this->content->path().'/'.ListingPhotoDownloader::REPORT_FILE;
        $lines = file($file, \FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);
        foreach ($lines as $i => $line) {
            if (str_starts_with($line, $key.';')) {
                $lines[$i] = $line.'yes';
            }
        }
        file_put_contents($file, implode("\r\n", $lines)."\r\n");
    }

    /**
     * @return array<string, array<string, string>> by key
     */
    private function report(): array
    {
        $handle = fopen($this->content->path().'/'.ListingPhotoDownloader::REPORT_FILE, 'r');
        self::assertIsResource($handle);
        fread($handle, 3);
        $header = fgetcsv($handle, null, ';', '"', '');
        self::assertSame(ListingPhotoDownloader::HEADER, $header);
        $rows = [];
        while (false !== $fields = fgetcsv($handle, null, ';', '"', '')) {
            $row = array_combine($header, array_map(strval(...), $fields));
            $rows[$row['key']] = $row;
        }
        fclose($handle);

        return $rows;
    }
}
