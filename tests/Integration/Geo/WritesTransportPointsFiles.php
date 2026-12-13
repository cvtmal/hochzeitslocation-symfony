<?php

declare(strict_types=1);

namespace App\Tests\Integration\Geo;

/**
 * The transport points fixture (seven rows around Kriens and Luzern, two airports) and
 * throwaway CSV files with the import's header, removed by removeTransportPointsFiles().
 */
trait WritesTransportPointsFiles
{
    private const FIXTURE = __DIR__.'/../../Fixtures/Geo/transport_points.csv';

    /** @var list<string> */
    private array $transportPointsFiles = [];

    private function transportPointsFile(string ...$rows): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'transport-points-');
        file_put_contents($file, implode("\n", ['kind,ref,name,lat,lng', ...$rows])."\n");
        $this->transportPointsFiles[] = $file;

        return $file;
    }

    private function removeTransportPointsFiles(): void
    {
        foreach ($this->transportPointsFiles as $file) {
            @unlink($file);
        }
        $this->transportPointsFiles = [];
    }
}
