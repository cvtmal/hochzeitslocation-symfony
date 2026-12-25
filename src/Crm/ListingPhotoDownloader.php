<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\ReadModel\ListingPlaceQuery;
use App\Crm\ValueObject\ListingPhotoCandidate;
use App\Crm\ValueObject\ListingPhotoJudgement;
use App\Crm\ValueObject\ListingPhotoReport;
use App\Venues\ContentReader;
use App\Venues\ContentYamlFile;
use App\Venues\Exception\InvalidWixExport;
use App\Venues\ValueObject\VenueKind;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Gives every listing folder of the eventlokale batch one Google photo (owner decisions O-2, O-6, O-8):
 * the folders under `<root>/eventlokale-listings/venues/` whose venue has a Google place ID in the
 * database and no photo yet. It writes files only: `photos/google.jpg` and one `photos:` entry in
 * venue.yaml, which the content import then brings in like any other venue photo. No page ever asks
 * Google for it.
 *
 * Per venue: Google's photos of the place (`ListingPhotoSource`, up to five landscape ones, each
 * downloaded once into the private cache `<root>/owner/listing-photos/<key>/`), then the picture check
 * (`ListingPhotoJudge`) in Google's order. The first exterior, hall or ship of quality 4 or more wins;
 * otherwise the best usable one; otherwise the venue stays without a photo. A check that gives no answer
 * leaves the venue without a photo too, and the next run asks again. The chosen picture goes through
 * `ListingPhotoLook`.
 *
 * Everything paid for is kept in the cache (the candidates, the originals, the judgements, what was
 * rejected), so a rerun asks only for what is missing. `reject` in the report CSV makes the next run drop
 * the chosen picture and take the next usable candidate. The report names the candidate a row shows, and
 * a reject counts only for that one: after a run that stopped half-way, the old report cannot reject a
 * picture nobody has seen. A venue whose place ID changed starts again with the new place.
 *
 * Without the model (`$useModel` false, the command's --no-model) no key is needed: the run writes the
 * next unchecked candidate of each venue as `<index>.preview.jpg` into the cache and waits. Whoever checks
 * the picture writes the answer beside it as `<index>.verdict.json`, in the model's schema (`subject`,
 * `suitable`, `quality`, `reason`); the next run reads it like a judgement of the model, and asks for the
 * following candidate only when the search goes on. A verdict outside the schema is ignored.
 */
final class ListingPhotoDownloader
{
    public const string CACHE = 'owner/listing-photos';
    public const string REPORT_FILE = 'owner/listing-photos-report.csv';
    public const string SHEET_FILE = 'owner/listing-photos.html';
    public const string PHOTO_FILE = 'google.jpg';

    public const array HEADER = ['key', 'name', 'place_id', 'result', 'candidate', 'subject', 'quality', 'reason', 'author', 'author_link', 'source_link', 'reject'];

    public const string RESULT_PHOTO = 'photo';
    public const string RESULT_KEPT = 'kept: has its photo';
    public const string RESULT_NO_PLACE = 'no place ID';
    public const string RESULT_NOT_IMPORTED = 'not imported yet';
    public const string RESULT_NO_CANDIDATES = 'none: Google has no landscape photo of 1200 px or more';
    public const string RESULT_NONE_SUITABLE = 'none: no candidate shows the location well enough';
    public const string RESULT_OVER_LIMIT = 'over the limit, not asked';
    public const string RESULT_OWN_PHOTO = 'kept: has another photo';
    public const string RESULT_FAILED_DETAILS = 'failed: place details';
    public const string RESULT_FAILED_DOWNLOAD = 'failed: no candidate could be downloaded';
    public const string RESULT_FAILED_JUDGE = 'failed: picture check gave no answer';
    public const string RESULT_WAITING = 'waiting: a preview is ready for the picture check';

    private const string STATE_FILE = 'state.json';
    private const string GOOGLE_FILE_PATTERN = '/^google\.[a-z]+$/';
    private const array YES = ['yes', 'ja', 'y', 'j', 'x', '1'];

    /** @var array<string, int> */
    private array $requests = [];

    public function __construct(
        private readonly ListingPhotoSource $source,
        private readonly ListingPhotoJudge $judge,
        private readonly ListingPhotoLook $look,
        private readonly ListingPlaceQuery $places,
        private readonly ContentReader $reader,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @param int|null $limit    ask Google or the model for this many venues at most; a venue the cache
     *                           settles without a request does not count
     * @param bool     $useModel false: never ask the model; take the verdict files and wait for the rest
     *
     * @throws InvalidWixExport for a folder whose venue.yaml cannot be read; it stays as it is
     */
    public function run(string $root, bool $dryRun, ?int $limit = null, bool $useModel = true): ListingPhotoReport
    {
        $root = rtrim($root, '/');
        $this->requests = ['details' => 0, 'downloads' => 0, 'judgements' => 0];
        $listingsRoot = EventlokaleVenueExporter::listingsRoot($root);
        $keys = is_dir($listingsRoot.'/venues') ? $this->reader->keys($listingsRoot)['keys'] : [];
        $placeIds = $this->places->placeIds();
        $rejects = $dryRun ? [] : self::rejects($root.'/'.self::REPORT_FILE);

        $results = [];
        $rows = [];
        $asked = 0;
        foreach ($keys as $key) {
            $folder = $listingsRoot.'/venues/'.$key;
            $document = ContentYamlFile::read($folder.'/venue.yaml', $key);
            if (null === $document) {
                continue;
            }
            $cache = $root.'/'.self::CACHE.'/'.$key;
            $state = self::readState($cache);
            $placeId = $placeIds[$key] ?? null;

            if (!$dryRun && null !== $placeId && null !== $state['placeId'] && $state['placeId'] !== $placeId) {
                // Staff set another place: the picture and the cache belong to the old one.
                if (self::hasGooglePhoto($document)) {
                    self::setPhoto($folder, $document, null);
                }
                self::removeDirectory($cache);
                $state = self::readState($cache);
            }
            if (null !== $state['chosen'] && ($rejects[$key] ?? null) === (string) $state['chosen']) {
                $state['rejected'][] = $state['chosen'];
                $state['chosen'] = null;
                self::writeState($cache, $state);
                self::setPhoto($folder, $document, null);
            }
            $settled = !self::needsRequests($state, $cache);

            $result = match (true) {
                self::hasGooglePhoto($document) => self::RESULT_KEPT,
                [] !== self::photos($document) => self::RESULT_OWN_PHOTO,
                !\array_key_exists($key, $placeIds) => self::RESULT_NOT_IMPORTED,
                null === $placeId => self::RESULT_NO_PLACE,
                !$settled && null !== $limit && $asked >= $limit => self::RESULT_OVER_LIMIT,
                $dryRun => $settled ? 'would use the cache' : 'would ask',
                default => null,
            };
            if (null === $result) {
                $asked += $settled ? 0 : 1;
                $result = $this->choose($folder, $cache, $document, $placeId, $state, $useModel);
                $state = self::readState($cache);
            } elseif ('would ask' === $result) {
                ++$asked;
            }

            $results[$result] = ($results[$result] ?? 0) + 1;
            $rows[] = self::row($key, $document, $placeId, $result, $state);
        }

        if ($dryRun) {
            return new ListingPhotoReport(true, \count($keys), $results, $this->requests, null, null);
        }

        $stream = fopen('php://temp', 'w+');
        if (false === $stream) {
            throw new \RuntimeException('Cannot open a temporary stream.');
        }
        CsvStream::write($stream, self::HEADER, array_map(static fn (array $row): array => array_values(array_intersect_key($row, array_flip(self::HEADER))), $rows));
        rewind($stream);
        ContentYamlFile::replace($root.'/'.self::REPORT_FILE, (string) stream_get_contents($stream));
        fclose($stream);
        ContentYamlFile::replace($root.'/'.self::SHEET_FILE, self::sheet($rows));

        return new ListingPhotoReport(false, \count($keys), $results, $this->requests, $root.'/'.self::REPORT_FILE, $root.'/'.self::SHEET_FILE);
    }

    /**
     * Writes every chosen picture again from its cached original, with today's look: no request, no key.
     *
     * @return int the pictures written
     *
     * @throws InvalidWixExport
     */
    public function relook(string $root, bool $dryRun): int
    {
        $root = rtrim($root, '/');
        $listingsRoot = EventlokaleVenueExporter::listingsRoot($root);
        $written = 0;
        foreach (is_dir($listingsRoot.'/venues') ? $this->reader->keys($listingsRoot)['keys'] : [] as $key) {
            $folder = $listingsRoot.'/venues/'.$key;
            $document = ContentYamlFile::read($folder.'/venue.yaml', $key);
            $cache = $root.'/'.self::CACHE.'/'.$key;
            $state = self::readState($cache);
            $original = null === $state['chosen'] ? null : self::candidate($state, $state['chosen'])?->file;
            if (null === $document || !self::hasGooglePhoto($document) || null === $original || !is_file($cache.'/'.$original)) {
                continue;
            }
            ++$written;
            if (!$dryRun) {
                $this->look->apply($cache.'/'.$original, $folder.'/photos/'.self::PHOTO_FILE);
            }
        }

        return $written;
    }

    /**
     * Drops the Google photo from every folder of this root; the next import then removes it from the
     * site. The cache stays, so a later run can put the pictures back without paying again.
     *
     * @return int the folders that had one
     *
     * @throws InvalidWixExport
     */
    public function remove(string $root, bool $dryRun): int
    {
        $listingsRoot = EventlokaleVenueExporter::listingsRoot(rtrim($root, '/'));
        $removed = 0;
        foreach (is_dir($listingsRoot.'/venues') ? $this->reader->keys($listingsRoot)['keys'] : [] as $key) {
            $folder = $listingsRoot.'/venues/'.$key;
            $document = ContentYamlFile::read($folder.'/venue.yaml', $key);
            if (null === $document || !self::hasGooglePhoto($document)) {
                continue;
            }
            ++$removed;
            if (!$dryRun) {
                self::setPhoto($folder, $document, null);
            }
        }

        return $removed;
    }

    /**
     * @param array{placeId: ?string, candidates: ?list<ListingPhotoCandidate>, judgements: array<int, ListingPhotoJudgement>, rejected: list<int>, chosen: ?int} $state
     */
    private function choose(string $folder, string $cache, \stdClass $document, string $placeId, array $state, bool $useModel): string
    {
        $state['placeId'] = $placeId;

        // Google's photo names expire. Details cost nothing, so a venue none of whose candidates was ever
        // downloaded is asked again; one with a download keeps its list, which the judgements refer to.
        $noneDownloaded = [] === array_filter($state['candidates'] ?? [], static fn (ListingPhotoCandidate $candidate): bool => null !== $candidate->file);
        if (null === $state['candidates'] || ([] !== $state['candidates'] && $noneDownloaded)) {
            try {
                ++$this->requests['details'];
                $state['candidates'] = $this->source->candidates($placeId);
            } catch (ExceptionInterface|\InvalidArgumentException) {
                return self::RESULT_FAILED_DETAILS;
            }
            self::writeState($cache, $state);
        }
        if ([] === $state['candidates']) {
            return self::RESULT_NO_CANDIDATES;
        }

        foreach ($state['candidates'] as $position => $candidate) {
            if (null === $candidate->file || !is_file($cache.'/'.$candidate->file)) {
                ++$this->requests['downloads'];
                $state['candidates'][$position] = $candidate->withFile($this->source->download($candidate, $cache));
                self::writeState($cache, $state);
            }
        }
        $available = array_values(array_filter($state['candidates'], static fn (ListingPhotoCandidate $candidate): bool => null !== $candidate->file && !\in_array($candidate->index, $state['rejected'], true)));
        if ([] === array_filter($state['candidates'], static fn (ListingPhotoCandidate $candidate): bool => null !== $candidate->file)) {
            return self::RESULT_FAILED_DOWNLOAD;
        }

        $name = \is_string($document->name ?? null) ? $document->name : '';
        $kind = VenueKind::tryFrom(\is_string($document->main_kind ?? null) ? $document->main_kind : '');
        $kindLabel = null === $kind ? '' : $kind->trans($this->translator, 'de');

        $best = null;
        foreach ($available as $candidate) {
            $judgement = $state['judgements'][$candidate->index] ?? self::readVerdict($cache, $candidate->index);
            if (null === $judgement) {
                try {
                    $preview = $this->look->preview($cache.'/'.$candidate->file);
                } catch (\RuntimeException) {
                    continue;
                }
                if (!$useModel) {
                    ContentYamlFile::replace($cache.'/'.$candidate->index.'.preview.jpg', $preview);

                    return self::RESULT_WAITING;
                }
                ++$this->requests['judgements'];
                $judgement = $this->judge->judge($preview, $name, $kindLabel);
                if (null === $judgement) {
                    return self::RESULT_FAILED_JUDGE;
                }
            }
            if (!isset($state['judgements'][$candidate->index])) {
                $state['judgements'][$candidate->index] = $judgement;
                self::writeState($cache, $state);
            }
            if (!$judgement->usable()) {
                continue;
            }
            $better = null === $best
                || $judgement->quality > $state['judgements'][$best->index]->quality
                || ($judgement->quality === $state['judgements'][$best->index]->quality && $judgement->subject->rank() < $state['judgements'][$best->index]->subject->rank());
            if ($better) {
                $best = $candidate;
            }
            if ($judgement->endsTheSearch()) {
                $best = $candidate;
                break;
            }
        }
        if (null === $best) {
            return self::RESULT_NONE_SUITABLE;
        }

        $this->look->apply($cache.'/'.$best->file, $folder.'/photos/'.self::PHOTO_FILE);
        $town = \is_string($document->address->town ?? null) ? $document->address->town : null;
        self::setPhoto($folder, $document, null === $town ? $name : $name.', '.$town);
        $state['chosen'] = $best->index;
        self::writeState($cache, $state);

        return self::RESULT_PHOTO;
    }

    /**
     * Writes the folder's Google entry (first in the gallery) or, for null, removes it with its file. Other
     * photos of the folder are kept.
     */
    private static function setPhoto(string $folder, \stdClass $document, ?string $alt): void
    {
        $entries = array_values(array_filter(self::photos($document), static fn (\stdClass $entry): bool => !self::isGoogle($entry)));
        if (null !== $alt) {
            $entry = new \stdClass();
            $entry->file = self::PHOTO_FILE;
            $entry->alt = new \stdClass();
            $entry->alt->de = mb_substr($alt, 0, 700);
            array_unshift($entries, $entry);
        }
        // Removed and set again, so the key is always the document's last, as the exporter writes it.
        unset($document->photos);
        if ([] !== $entries) {
            $document->photos = $entries;
        }
        ContentYamlFile::replace($folder.'/venue.yaml', ContentYamlFile::dump($document));
        if (null === $alt) {
            foreach (glob($folder.'/photos/google.*') ?: [] as $file) {
                unlink($file);
            }
            @rmdir($folder.'/photos');
        }
    }

    /**
     * @return list<\stdClass>
     */
    private static function photos(\stdClass $document): array
    {
        return array_values(array_filter(\is_array($document->photos ?? null) ? $document->photos : [], static fn (mixed $entry): bool => $entry instanceof \stdClass));
    }

    private static function hasGooglePhoto(\stdClass $document): bool
    {
        return [] !== array_filter(self::photos($document), self::isGoogle(...));
    }

    private static function isGoogle(\stdClass $entry): bool
    {
        return \is_string($entry->file ?? null) && 1 === preg_match(self::GOOGLE_FILE_PATTERN, $entry->file);
    }

    /**
     * @param array{placeId: ?string, candidates: ?list<ListingPhotoCandidate>, judgements: array<int, ListingPhotoJudgement>, rejected: list<int>, chosen: ?int} $state
     *
     * @return array<string, ?string> the report's columns and, for the contact sheet, `before` and `after`
     */
    private static function row(string $key, \stdClass $document, ?string $placeId, string $result, array $state): array
    {
        $chosen = null === $state['chosen'] ? null : self::candidate($state, $state['chosen']);
        $judgement = null === $chosen ? null : $state['judgements'][$chosen->index] ?? null;
        $shown = null !== $chosen && self::hasGooglePhoto($document);

        return [
            'key' => $key,
            'name' => \is_string($document->name ?? null) ? $document->name : '',
            'place_id' => $placeId,
            'result' => $result,
            'candidate' => $shown ? (string) $chosen->index : null,
            'subject' => $shown ? $judgement?->subject->value : null,
            'quality' => $shown && null !== $judgement ? (string) $judgement->quality : null,
            'reason' => $shown ? $judgement?->reason : self::lastReason($state),
            'author' => $shown ? $chosen->author : null,
            'author_link' => $shown ? $chosen->authorUri : null,
            'source_link' => $shown ? $chosen->sourceUri : null,
            'reject' => null,
            'before' => $shown && null !== $chosen->file ? 'listing-photos/'.$key.'/'.$chosen->file : null,
            'after' => $shown ? '../'.EventlokaleVenueExporter::LISTINGS_ROOT.'/venues/'.$key.'/photos/'.self::PHOTO_FILE : null,
        ];
    }

    /**
     * Why a venue has no picture: what the check said about each candidate it looked at.
     *
     * @param array{placeId: ?string, candidates: ?list<ListingPhotoCandidate>, judgements: array<int, ListingPhotoJudgement>, rejected: list<int>, chosen: ?int} $state
     */
    private static function lastReason(array $state): ?string
    {
        $reasons = [];
        foreach ($state['judgements'] as $index => $judgement) {
            $reasons[] = \sprintf('%d: %s %d%s', $index + 1, $judgement->subject->value, $judgement->quality, \in_array($index, $state['rejected'], true) ? ' (rejected)' : '');
        }

        return [] === $reasons ? null : implode('; ', $reasons);
    }

    /**
     * @param array{placeId: ?string, candidates: ?list<ListingPhotoCandidate>, judgements: array<int, ListingPhotoJudgement>, rejected: list<int>, chosen: ?int} $state
     */
    private static function candidate(array $state, int $index): ?ListingPhotoCandidate
    {
        foreach ($state['candidates'] ?? [] as $candidate) {
            if ($candidate->index === $index) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @return array{placeId: ?string, candidates: ?list<ListingPhotoCandidate>, judgements: array<int, ListingPhotoJudgement>, rejected: list<int>, chosen: ?int}
     */
    private static function readState(string $cache): array
    {
        $state = ['placeId' => null, 'candidates' => null, 'judgements' => [], 'rejected' => [], 'chosen' => null];
        $contents = is_file($cache.'/'.self::STATE_FILE) ? file_get_contents($cache.'/'.self::STATE_FILE) : false;
        $data = false === $contents ? null : json_decode($contents, true);
        if (!\is_array($data)) {
            return $state;
        }

        $state['placeId'] = \is_string($data['placeId'] ?? null) ? $data['placeId'] : null;
        if (\is_array($data['candidates'] ?? null)) {
            $state['candidates'] = array_values(array_filter(array_map(static fn (mixed $candidate): ?ListingPhotoCandidate => \is_array($candidate) ? ListingPhotoCandidate::fromArray($candidate) : null, $data['candidates'])));
        }
        foreach (\is_array($data['judgements'] ?? null) ? $data['judgements'] : [] as $index => $judgement) {
            $judgement = ListingPhotoJudgement::fromArray($judgement);
            if (null !== $judgement) {
                $state['judgements'][(int) $index] = $judgement;
            }
        }
        $state['rejected'] = array_values(array_filter(\is_array($data['rejected'] ?? null) ? $data['rejected'] : [], \is_int(...)));
        $state['chosen'] = \is_int($data['chosen'] ?? null) ? $data['chosen'] : null;

        return $state;
    }

    /**
     * @param array{placeId: ?string, candidates: ?list<ListingPhotoCandidate>, judgements: array<int, ListingPhotoJudgement>, rejected: list<int>, chosen: ?int} $state
     */
    private static function writeState(string $cache, array $state): void
    {
        ContentYamlFile::replace($cache.'/'.self::STATE_FILE, json_encode([
            'placeId' => $state['placeId'],
            'candidates' => null === $state['candidates'] ? null : array_map(static fn (ListingPhotoCandidate $candidate): array => $candidate->toArray(), $state['candidates']),
            'judgements' => array_map(static fn (ListingPhotoJudgement $judgement): array => $judgement->toArray(), $state['judgements']),
            'rejected' => $state['rejected'],
            'chosen' => $state['chosen'],
        ], \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));
    }

    /**
     * The keys whose `reject` cell of the last report says yes, with the candidate that row showed.
     *
     * @return array<string, string> key → candidate index as the report wrote it
     */
    private static function rejects(string $file): array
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
            $keyColumn = \is_array($header) ? array_search('key', $header, true) : false;
            $rejectColumn = \is_array($header) ? array_search('reject', $header, true) : false;
            $candidateColumn = \is_array($header) ? array_search('candidate', $header, true) : false;
            if (false === $keyColumn || false === $rejectColumn || false === $candidateColumn) {
                return [];
            }
            $rejects = [];
            while (false !== $fields = fgetcsv($handle, null, CsvStream::SEPARATOR, CsvStream::ENCLOSURE, CsvStream::ESCAPE)) {
                $key = $fields[$keyColumn] ?? null;
                if (\is_string($key) && \in_array(mb_strtolower(trim((string) ($fields[$rejectColumn] ?? ''))), self::YES, true)) {
                    $rejects[$key] = trim((string) ($fields[$candidateColumn] ?? ''));
                }
            }

            return $rejects;
        } finally {
            fclose($handle);
        }
    }

    /** A picture check written by hand next to its preview, in the model's schema; null when absent or malformed. */
    private static function readVerdict(string $cache, int $index): ?ListingPhotoJudgement
    {
        $file = $cache.'/'.$index.'.verdict.json';
        $contents = is_file($file) ? file_get_contents($file) : false;

        return false === $contents ? null : ListingPhotoJudgement::fromArray(json_decode($contents, true));
    }

    /**
     * Whether choosing this venue's picture would ask Google or the model for anything.
     *
     * @param array{placeId: ?string, candidates: ?list<ListingPhotoCandidate>, judgements: array<int, ListingPhotoJudgement>, rejected: list<int>, chosen: ?int} $state
     */
    private static function needsRequests(array $state, string $cache): bool
    {
        if (null === $state['candidates']) {
            return true;
        }
        foreach ($state['candidates'] as $candidate) {
            if (null === $candidate->file || !is_file($cache.'/'.$candidate->file)) {
                return true;
            }
            if (\in_array($candidate->index, $state['rejected'], true)) {
                continue;
            }
            $judgement = $state['judgements'][$candidate->index] ?? null;
            if (null === $judgement) {
                return true;
            }
            if ($judgement->endsTheSearch()) {
                return false;
            }
        }

        return false;
    }

    /**
     * The local contact sheet: every chosen picture, the weakest first, before and after the look, then the
     * venues without one. It names local files only and stays git-ignored with the rest of content/.
     *
     * @param list<array<string, ?string>> $rows
     */
    private static function sheet(array $rows): string
    {
        $escape = static fn (?string $text): string => htmlspecialchars((string) $text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
        $with = array_values(array_filter($rows, static fn (array $row): bool => null !== $row['after']));
        usort($with, static fn (array $a, array $b): int => [(int) $a['quality'], $a['key']] <=> [(int) $b['quality'], $b['key']]);
        $without = array_values(array_filter($rows, static fn (array $row): bool => null === $row['after']));

        $cards = '';
        foreach ($with as $row) {
            $cards .= \sprintf(
                "<figure><div class=\"pair\"><img loading=\"lazy\" src=\"%s\" alt=\"before\"><img loading=\"lazy\" src=\"%s\" alt=\"after\"></div><figcaption><b>%s</b><br>%s · quality %s<br>%s<br><code>%s</code></figcaption></figure>\n",
                $escape($row['before']),
                $escape($row['after']),
                $escape($row['name']),
                $escape($row['subject']),
                $escape($row['quality']),
                $escape($row['reason']),
                $escape($row['key']),
            );
        }
        $list = '';
        foreach ($without as $row) {
            $list .= \sprintf("<tr><td>%s</td><td>%s</td><td>%s</td><td><code>%s</code></td></tr>\n", $escape($row['name']), $escape($row['result']), $escape($row['reason']), $escape($row['key']));
        }

        return \sprintf(
            <<<'HTML'
                <!doctype html>
                <html lang="en">
                <meta charset="utf-8">
                <title>Listing photos</title>
                <style>
                body{font:14px/1.4 system-ui,sans-serif;margin:24px;color:#222}
                .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(420px,1fr));gap:20px}
                figure{margin:0;border:1px solid #ddd;border-radius:8px;overflow:hidden}
                .pair{display:grid;grid-template-columns:1fr 1fr;gap:2px;background:#ddd}
                .pair img{width:100%%;aspect-ratio:3/2;object-fit:cover;display:block}
                figcaption{padding:8px 10px}
                code{font-size:12px;color:#666}
                table{border-collapse:collapse;margin-top:12px}
                td{border-top:1px solid #ddd;padding:4px 10px 4px 0;vertical-align:top}
                </style>
                <h1>Listing photos</h1>
                <p>%d venues with a picture, the weakest first; in each pair the cached original (cropped by the browser) on the left and the published picture on the right. %d venues without one are listed below. To drop a picture, write yes into the reject column of listing-photos-report.csv and run the command again.</p>
                <div class="grid">
                %s</div>
                <h2>Without a picture (%d)</h2>
                <table>
                %s</table>
                </html>

                HTML,
            \count($with),
            \count($without),
            $cards,
            \count($without),
            $list,
        );
    }

    private static function removeDirectory(string $directory): void
    {
        foreach (glob($directory.'/{,.}[!.]*', \GLOB_BRACE) ?: [] as $file) {
            is_dir($file) ? self::removeDirectory($file) : unlink($file);
        }
        @rmdir($directory);
    }
}
