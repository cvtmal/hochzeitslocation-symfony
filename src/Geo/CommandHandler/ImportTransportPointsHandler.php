<?php

declare(strict_types=1);

namespace App\Geo\CommandHandler;

use App\Geo\Command\ImportTransportPoints;
use App\Geo\Exception\InvalidTransportPointsFile;
use App\Geo\ValueObject\ImportTransportPointsResult;
use App\Geo\ValueObject\TransportKind;
use App\Geo\ValueObject\TransportPointCounts;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Uid\EntityId;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Loads data/geo/transport_points.csv into transport_points (#85). For each kind with at least
 * one valid row in the file: new refs are created, refs whose name or coordinates changed are
 * updated, and refs of that kind missing from the file are deleted. A kind with no valid row in
 * the file is left alone, so a file of stations only never empties the exits. A bad row (wrong
 * column count, unknown kind, empty or too long ref/name, coordinates outside the table's box,
 * a repeated kind and ref) is counted and skipped.
 */
final class ImportTransportPointsHandler implements CommandHandlerInterface
{
    private const HEADER = ['kind', 'ref', 'name', 'lat', 'lng'];
    private const MAX_REF = 80;
    private const MAX_NAME = 150;
    // The CHECKs of transport_points: wider than Switzerland, as EuroAirport lies in France.
    private const LAT_MIN = 45.0;
    private const LAT_MAX = 48.5;
    private const LNG_MIN = 5.0;
    private const LNG_MAX = 11.0;
    private const CHUNK = 500;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function __invoke(ImportTransportPoints $command): ImportTransportPointsResult
    {
        [$rows, $invalid, $unknownKind] = $this->read($command->file);

        $counts = [];
        foreach (TransportKind::cases() as $kind) {
            $fileRows = $rows[$kind->value] ?? [];
            $kindInvalid = $invalid[$kind->value] ?? 0;
            if ([] === $fileRows) {
                if ($kindInvalid > 0) {
                    $counts[$kind->value] = new TransportPointCounts(0, 0, 0, 0, $kindInvalid);
                }

                continue;
            }

            $stored = $this->stored($kind);
            $changed = [];
            $created = $updated = 0;
            foreach ($fileRows as $ref => $row) {
                $current = $stored[$ref] ?? null;
                if (null === $current) {
                    ++$created;
                    $changed[] = $row;
                } elseif ($current !== $row) {
                    ++$updated;
                    $changed[] = $row;
                }
            }
            // Keys are refs; PHP turns a numeric ref (a BAV number) into an int key, hence strval.
            $stale = array_map(strval(...), array_keys(array_diff_key($stored, $fileRows)));

            if (!$command->dryRun) {
                $this->upsert($kind, $changed);
                $this->delete($kind, $stale);
            }

            $counts[$kind->value] = new TransportPointCounts(
                created: $created,
                updated: $updated,
                unchanged: \count($fileRows) - $created - $updated,
                deleted: \count($stale),
                invalid: $kindInvalid,
            );
        }

        return new ImportTransportPointsResult($counts, $unknownKind);
    }

    /**
     * Valid rows by kind and ref, the count of invalid rows by kind, the count of rows of an unknown kind.
     *
     * @return array{array<string, array<string, array{ref: string, name: string, lat: float, lng: float}>>, array<string, int>, int}
     */
    private function read(string $path): array
    {
        $handle = is_file($path) && is_readable($path) ? @fopen($path, 'r') : false;
        if (false === $handle) {
            throw InvalidTransportPointsFile::unreadable($path);
        }

        try {
            $header = fgets($handle);
            $header = false === $header ? '' : trim(preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? '');
            if (self::HEADER !== str_getcsv($header, ',', '"', '')) {
                throw InvalidTransportPointsFile::unexpectedHeader($path, $header);
            }

            $rows = [];
            $invalid = [];
            $unknownKind = 0;
            while (false !== ($line = fgets($handle))) {
                if ('' === trim($line)) {
                    continue;
                }
                $fields = str_getcsv(rtrim($line, "\r\n"), ',', '"', '');
                $kind = TransportKind::tryFrom((string) ($fields[0] ?? ''));
                if (null === $kind) {
                    ++$unknownKind;

                    continue;
                }

                $row = self::row($fields);
                if (null === $row || isset($rows[$kind->value][$row['ref']])) {
                    $invalid[$kind->value] = ($invalid[$kind->value] ?? 0) + 1;

                    continue;
                }
                $rows[$kind->value][$row['ref']] = $row;
            }

            return [$rows, $invalid, $unknownKind];
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param list<string|null> $fields
     *
     * @return array{ref: string, name: string, lat: float, lng: float}|null
     */
    private static function row(array $fields): ?array
    {
        if (5 !== \count($fields)) {
            return null;
        }
        $ref = trim((string) $fields[1]);
        $name = trim((string) $fields[2]);
        $lat = trim((string) $fields[3]);
        $lng = trim((string) $fields[4]);
        if ('' === $ref || mb_strlen($ref) > self::MAX_REF || '' === $name || mb_strlen($name) > self::MAX_NAME) {
            return null;
        }
        if (!is_numeric($lat) || !is_numeric($lng)) {
            return null;
        }
        $lat = (float) $lat;
        $lng = (float) $lng;
        if ($lat < self::LAT_MIN || $lat > self::LAT_MAX || $lng < self::LNG_MIN || $lng > self::LNG_MAX) {
            return null;
        }

        return ['ref' => $ref, 'name' => $name, 'lat' => $lat, 'lng' => $lng];
    }

    /**
     * @return array<string, array{ref: string, name: string, lat: float, lng: float}>
     */
    private function stored(TransportKind $kind): array
    {
        $stored = [];
        foreach ($this->connection->iterateAssociative(
            'SELECT ref, name, lat, lng FROM transport_points WHERE kind = :kind',
            ['kind' => $kind->value],
        ) as $row) {
            \assert(\is_string($row['ref']) && \is_string($row['name']));
            \assert(is_numeric($row['lat']) && is_numeric($row['lng']));
            $stored[$row['ref']] = ['ref' => $row['ref'], 'name' => $row['name'], 'lat' => (float) $row['lat'], 'lng' => (float) $row['lng']];
        }

        return $stored;
    }

    /**
     * @param list<array{ref: string, name: string, lat: float, lng: float}> $rows
     */
    private function upsert(TransportKind $kind, array $rows): void
    {
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            $values = [];
            $params = [];
            foreach ($chunk as $i => $row) {
                $values[] = \sprintf('(:id%1$d, :kind, :ref%1$d, :name%1$d, :lat%1$d, :lng%1$d)', $i);
                $params['id'.$i] = EntityId::generate();
                $params['ref'.$i] = $row['ref'];
                $params['name'.$i] = $row['name'];
                $params['lat'.$i] = $row['lat'];
                $params['lng'.$i] = $row['lng'];
            }
            $params['kind'] = $kind->value;

            $this->connection->executeStatement(
                'INSERT INTO transport_points (id, kind, ref, name, lat, lng) VALUES '.implode(', ', $values).'
                ON CONFLICT (kind, ref) DO UPDATE
                    SET name = EXCLUDED.name, lat = EXCLUDED.lat, lng = EXCLUDED.lng, updated_at = CURRENT_TIMESTAMP
                    WHERE (transport_points.name, transport_points.lat, transport_points.lng)
                        IS DISTINCT FROM (EXCLUDED.name, EXCLUDED.lat, EXCLUDED.lng)',
                $params,
            );
        }
    }

    /**
     * @param list<string> $refs
     */
    private function delete(TransportKind $kind, array $refs): void
    {
        foreach (array_chunk($refs, self::CHUNK) as $chunk) {
            $this->connection->executeStatement(
                'DELETE FROM transport_points WHERE kind = :kind AND ref IN (:refs)',
                ['kind' => $kind->value, 'refs' => $chunk],
                ['refs' => ArrayParameterType::STRING],
            );
        }
    }
}
