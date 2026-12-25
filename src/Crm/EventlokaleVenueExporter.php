<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\Exception\InvalidCustomerSheet;
use App\Crm\Exception\UnusableEventlokaleVenue;
use App\Crm\ReadModel\CustomerMatchQuery;
use App\Crm\ReadModel\ListedVenueQuery;
use App\Crm\ReadModel\ZipTownQuery;
use App\Crm\ValueObject\EventlokaleExportReport;
use App\Crm\ValueObject\EventlokaleListing;
use App\Crm\ValueObject\EventlokaleRefusal;
use App\Crm\ValueObject\EventlokaleResult;
use App\Crm\ValueObject\EventlokaleSubject;
use App\Crm\ValueObject\EventlokaleVerdict;
use App\Crm\ValueObject\SheetText;
use App\Venues\ContentYamlFile;
use App\Venues\Exception\InvalidWixExport;
use App\Venues\ValueObject\VenueStatus;

/**
 * Writes a content folder for every wedding venue of the eventlokale crawl that the site does not have
 * yet, into a content root of its own, `<root>/eventlokale-listings/venues/<key>/venue.yaml`, so the
 * owner's folders stay untouched. It writes files only: `app:venues:import <root>/eventlokale-listings`
 * stays the one write path. Never import that root with --prune, which would unpublish every unedited
 * venue of the other root.
 *
 * Sources: the crawl cache (`EventlokaleCache`), the database (the venues the site has, the towns) and the
 * "Absage" rows of the owner's customer sheet. `package` is never written, so a new venue is Gratis.
 * Deterministic: a second run changes no byte. A folder keeps its `photos` key and files, which
 * `app:crm:download-listing-photos` owns.
 *
 * Every row of the crawl lands in the report CSV with its result and reason. Its `include` column lets a
 * person release a doubtful row: `yes` there exports it on the next run, and every run keeps the column.
 */
final class EventlokaleVenueExporter
{
    public const string LISTINGS_ROOT = 'eventlokale-listings';
    public const string REPORT_FILE = 'owner/eventlokale-venues-report.csv';
    public const string CUSTOMER_SHEET = 'owner/kunden-master.csv';
    public const string REFUSED_STATUS = 'Absage';

    public const array HEADER = ['eventlokale_id', 'name', 'key', 'result', 'reason', 'venue_number', 'notes', 'include'];

    private const string FILE = 'venue.yaml';
    private const array INCLUDE_YES = ['yes', 'ja', 'y', 'j', 'x', '1'];

    public function __construct(
        private readonly EventlokaleVenueMapper $mapper,
        private readonly ListedVenueQuery $venues,
        private readonly ZipTownQuery $towns,
        private readonly CustomerMatchQuery $folder,
    ) {
    }

    public static function listingsRoot(string $root): string
    {
        return rtrim($root, '/').'/'.self::LISTINGS_ROOT;
    }

    /**
     * @param int|null $limit write at most this many folders, by eventlokale id
     *
     * @throws InvalidCustomerSheet when the customer sheet is missing or unreadable: without the refusals
     *                              nothing is exported
     * @throws InvalidWixExport     for a folder whose venue.yaml cannot be read; it stays as it is
     */
    public function export(string $root, bool $dryRun, ?int $limit, VenueStatus $status): EventlokaleExportReport
    {
        $root = rtrim($root, '/');
        $cache = new EventlokaleCache($root);
        $items = $cache->readIndex()['items'];
        usort($items, static fn (array $a, array $b): int => self::id($a) <=> self::id($b));
        $terms = $cache->readTaxonomies();
        $buildings = self::termNames($terms, 'buildings');
        $locations = self::termNames($terms, 'locations');

        $details = [];
        $raw = [];
        foreach ($items as $item) {
            $id = self::id($item);
            $detail = self::slim($cache->readDetail($id));
            $details[$id] = $detail;
            $raw[$id] = [
                'name' => self::clean(self::at($detail, 'general_data.full_name')) ?? self::clean($item['name'] ?? null) ?? '',
                'zip' => EventlokaleVenueMapper::zip($item, $detail),
                'place' => EventlokaleVenueMapper::place($item, $detail),
            ];
        }

        $sheet = iterator_to_array(CustomerSheet::rows($root.'/'.self::CUSTOMER_SHEET));
        $refusedRows = array_filter($sheet, static fn ($row): bool => self::REFUSED_STATUS === $row->status && null !== $row->name);

        $keys = $this->folder->fold([
            ...array_values(array_filter(array_column($raw, 'name'), static fn (string $name): bool => '' !== $name)),
            ...array_values(array_filter(array_column($raw, 'place'))),
            ...array_values(array_map(static fn ($row): string => (string) $row->name, $refusedRows)),
        ]);
        $zipTowns = $this->towns->byZip(array_values(array_filter(array_column($raw, 'zip'))));

        $refusals = [];
        foreach ($refusedRows as $number => $row) {
            $refusals[] = new EventlokaleRefusal(
                $number,
                $keys[(string) $row->name] ?? '',
                null === $row->email ? null : mb_strtolower($row->email),
                EventlokaleVenueMatcher::host($row->website),
                $row->region,
            );
        }

        $subjects = [];
        foreach ($items as $item) {
            $id = self::id($item);
            $detail = $details[$id];
            $zip = $raw[$id]['zip'];
            $email = self::clean(self::at($detail, 'owner.email'));
            // The list item's pin, else the detail's, as the mapper reads it.
            $lat = $item['lat'] ?? self::at($detail, 'address.lat');
            $lng = $item['lng'] ?? self::at($detail, 'address.lng');
            $subjects[$id] = new EventlokaleSubject(
                $id,
                $keys[$raw[$id]['name']] ?? '',
                $zip,
                null === $email ? null : mb_strtolower($email),
                EventlokaleVenueMatcher::host(self::clean(self::at($detail, 'owner.website')) ?? self::clean(self::at($detail, 'general_data.website'))),
                is_numeric($lat) && is_numeric($lng) ? (float) $lat : null,
                is_numeric($lat) && is_numeric($lng) ? (float) $lng : null,
                null === $zip ? [] : array_values(array_unique(array_map(static fn ($town): string => $town->cantonCode, $zipTowns[$zip] ?? []))),
            );
        }
        $matcher = new EventlokaleVenueMatcher($this->venues->all(), $refusals, array_values($subjects));

        $listingsRoot = self::listingsRoot($root);
        $existing = self::existingFolders($listingsRoot);
        $include = self::includeColumn($root.'/'.self::REPORT_FILE);

        $results = array_fill_keys(array_map(static fn (EventlokaleResult $result): string => $result->value, EventlokaleResult::cases()), 0);
        $folders = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'overLimit' => 0];
        $reasons = [];
        $dropped = [];
        $notes = [];
        $rows = [];
        $written = [];
        $exported = [];

        foreach ($items as $item) {
            $id = self::id($item);
            $listing = null;
            $verdict = $matcher->match($subjects[$id]);
            if ($verdict->is(EventlokaleResult::Export) || $verdict->is(EventlokaleResult::Doubtful)) {
                try {
                    if ([] === $details[$id]) {
                        throw UnusableEventlokaleVenue::noDetail();
                    }
                    $place = $raw[$id]['place'];
                    $listing = $this->mapper->map(
                        $id,
                        $item,
                        $details[$id],
                        $buildings,
                        $locations,
                        null === $place ? null : [$place, $keys[$place] ?? ''],
                        null === $raw[$id]['zip'] ? [] : $zipTowns[$raw[$id]['zip']] ?? [],
                    );
                } catch (UnusableEventlokaleVenue $exception) {
                    $verdict = EventlokaleVerdict::unusable($exception->getMessage());
                }
            }
            if ($verdict->is(EventlokaleResult::Doubtful) && \in_array(mb_strtolower(trim($include[$id] ?? '')), self::INCLUDE_YES, true)) {
                $verdict = EventlokaleVerdict::released($verdict->reason);
            }

            ++$results[$verdict->result->value];
            $key = $existing[$id] ?? $listing?->key;
            if ($verdict->is(EventlokaleResult::Export)) {
                \assert(null !== $listing && null !== $key);
                $exported[$id] = true;
                if (null !== $limit && \count($written) >= $limit) {
                    ++$folders['overLimit'];
                } else {
                    ++$folders[$this->write($listingsRoot.'/venues/'.$key, $listing, $status, $dryRun)];
                    $written[$id] = true;
                    foreach ($listing->notes as $note) {
                        $dropped[$note] = ($dropped[$note] ?? 0) + 1;
                    }
                }
            } else {
                $reason = (string) preg_replace('/\d+/', 'N', $verdict->result->value.': '.$verdict->reason);
                $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
            }

            $rows[] = [
                (string) $id,
                $raw[$id]['name'],
                $verdict->is(EventlokaleResult::Export) ? $key : null,
                $verdict->result->value,
                $verdict->reason,
                null === $verdict->venueNumber ? null : (string) $verdict->venueNumber,
                $verdict->is(EventlokaleResult::Export) ? implode('; ', $listing->notes) : null,
                $include[$id] ?? null,
            ];
        }

        foreach ($existing as $id => $key) {
            // A folder over the limit is still this run's; one whose row is no longer exported is not.
            if (!isset($exported[$id])) {
                $notes[] = $key.': a folder of an earlier run that this run does not export; left alone';
            }
        }

        arsort($reasons);
        arsort($dropped);
        $this->writeReport($root.'/'.self::REPORT_FILE, $rows);

        return new EventlokaleExportReport($dryRun, \count($items), $results, $reasons, $folders, $dropped, $notes, $root.'/'.self::REPORT_FILE);
    }

    /**
     * @return 'created'|'updated'|'unchanged'
     *
     * @throws InvalidWixExport
     */
    private function write(string $folder, EventlokaleListing $listing, VenueStatus $status, bool $dryRun): string
    {
        $file = $folder.'/'.self::FILE;
        $before = ContentYamlFile::read($file, basename($folder));
        $document = self::document($listing, $status);
        if (null !== $before && isset($before->photos)) {
            $document->photos = $before->photos;
        }
        $after = ContentYamlFile::dump($document);

        if (null !== $before && $after === file_get_contents($file)) {
            return 'unchanged';
        }
        if (!$dryRun) {
            ContentYamlFile::replace($file, $after);
        }

        return null === $before ? 'created' : 'updated';
    }

    /** The venue.yaml of a listing, its keys in a fixed order; `photos` is appended by the caller. */
    private static function document(EventlokaleListing $listing, VenueStatus $status): \stdClass
    {
        $document = new \stdClass();
        $document->name = $listing->name;
        $document->main_kind = $listing->mainKind;
        if (VenueStatus::Published !== $status) {
            $document->status = $status->value;
        }
        $document->capacity = new \stdClass();
        if (null !== $listing->capacityMin) {
            $document->capacity->min = $listing->capacityMin;
        }
        $document->capacity->max = $listing->capacityMax;

        $document->address = new \stdClass();
        if (null !== $listing->street) {
            $document->address->street = $listing->street;
        }
        $document->address->zip = $listing->zip;
        $document->address->town = $listing->town;
        $document->address->canton = $listing->cantonCode;

        if (null !== $listing->lat && null !== $listing->lng) {
            $document->geo = new \stdClass();
            $document->geo->lat = $listing->lat;
            $document->geo->lng = $listing->lng;
        }

        $document->contact = new \stdClass();
        if (null !== $listing->phone) {
            $document->contact->phone = $listing->phone;
        }
        $document->contact->inquiry_email = $listing->inquiryEmail;
        if (null !== $listing->website) {
            $document->contact->website = $listing->website;
        }

        if ([] !== $listing->settings || [] !== $listing->furtherKinds) {
            $document->terms = new \stdClass();
            if ([] !== $listing->settings) {
                $document->terms->setting = $listing->settings;
            }
            if ([] !== $listing->furtherKinds) {
                $document->terms->kind = $listing->furtherKinds;
            }
        }
        if (null !== $listing->mainSetting) {
            $document->main_terms = new \stdClass();
            $document->main_terms->setting = $listing->mainSetting;
        }

        $document->translations = new \stdClass();
        $document->translations->de = new \stdClass();
        $document->translations->de->summary = $listing->summary;

        return $document;
    }

    /**
     * The folders of this batch that are there, found by the id their key ends in, so a venue keeps its
     * folder whatever its name becomes.
     *
     * @return array<int, string> eventlokale id → key
     */
    private static function existingFolders(string $listingsRoot): array
    {
        $folders = [];
        foreach (is_dir($listingsRoot.'/venues') ? (scandir($listingsRoot.'/venues') ?: []) : [] as $entry) {
            if (1 === preg_match(EventlokaleVenueMapper::KEY_PATTERN, $entry, $match) && is_dir($listingsRoot.'/venues/'.$entry)) {
                $folders[(int) $match[1]] = $entry;
            }
        }
        ksort($folders);

        return $folders;
    }

    /**
     * The `include` cells of the last report, by eventlokale id.
     *
     * @return array<int, string>
     */
    private static function includeColumn(string $file): array
    {
        $handle = is_file($file) ? fopen($file, 'r') : false;
        if (false === $handle) {
            return [];
        }
        try {
            if (CsvStream::BOM !== fread($handle, \strlen(CsvStream::BOM))) {
                rewind($handle);
            }
            $header = fgetcsv($handle, null, CsvStream::SEPARATOR, CsvStream::ENCLOSURE, CsvStream::ESCAPE);
            $idColumn = \is_array($header) ? array_search('eventlokale_id', $header, true) : false;
            $includeColumn = \is_array($header) ? array_search('include', $header, true) : false;
            if (false === $idColumn || false === $includeColumn) {
                return [];
            }
            $include = [];
            while (false !== $fields = fgetcsv($handle, null, CsvStream::SEPARATOR, CsvStream::ENCLOSURE, CsvStream::ESCAPE)) {
                $id = $fields[$idColumn] ?? null;
                $value = trim((string) ($fields[$includeColumn] ?? ''));
                if (\is_string($id) && ctype_digit($id) && '' !== $value) {
                    $include[(int) $id] = $value;
                }
            }

            return $include;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param list<list<string|null>> $rows
     */
    private function writeReport(string $file, array $rows): void
    {
        $stream = fopen('php://temp', 'w+');
        if (false === $stream) {
            throw new \RuntimeException('Cannot open a temporary stream.');
        }
        CsvStream::write($stream, self::HEADER, $rows);
        rewind($stream);
        ContentYamlFile::replace($file, (string) stream_get_contents($stream));
        fclose($stream);
    }

    /**
     * The parts of a detail payload the listing reads. A payload is tens of kilobytes of photos, rooms and
     * texts, which are not taken over, and the whole crawl does not fit into memory.
     *
     * @param array<mixed>|null $detail
     *
     * @return array<string, mixed> empty without a payload
     */
    private static function slim(?array $detail): array
    {
        if (null === $detail) {
            return [];
        }
        $pick = static fn (mixed $section, array $keys): array => \is_array($section) ? array_intersect_key($section, array_flip($keys)) : [];

        return [
            'max_capacity' => $detail['max_capacity'] ?? null,
            'general_data' => $pick($detail['general_data'] ?? null, ['full_name', 'website']),
            'address' => $pick($detail['address'] ?? null, ['street', 'street_number', 'zip', 'place', 'lat', 'lng']),
            'owner' => $pick($detail['owner'] ?? null, ['phone', 'mobile', 'email', 'website']),
        ];
    }

    /**
     * @param array<mixed> $taxonomies
     *
     * @return array<int, string> term id → German name
     */
    private static function termNames(array $taxonomies, string $group): array
    {
        $names = [];
        $terms = self::at($taxonomies, 'taxonomies.'.$group);
        foreach (\is_array($terms) ? $terms : [] as $term) {
            $id = self::at($term, 'id');
            $name = self::clean(self::at($term, 'name'));
            if (\is_int($id) && null !== $name) {
                $names[$id] = $name;
            }
        }

        return $names;
    }

    /**
     * @param array<mixed> $item
     */
    private static function id(array $item): int
    {
        $id = $item['id'] ?? null;

        return \is_int($id) ? $id : (is_numeric($id) ? (int) $id : 0);
    }

    private static function clean(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $text = SheetText::clean(strip_tags(html_entity_decode($value, \ENT_QUOTES | \ENT_HTML5, 'UTF-8')));

        return '' === $text ? null : $text;
    }

    private static function at(mixed $data, string $path): mixed
    {
        foreach (explode('.', $path) as $key) {
            if (!\is_array($data) || !\array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }

        return $data;
    }
}
