<?php

declare(strict_types=1);

namespace App\Geo;

use App\Geo\ValueObject\GeocodedPoint;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * An address to coordinates through swisstopo's SearchServer (#85, D-R1, P-1), for the address
 * card's save: no key, WGS84 with `sr=4326`, one result. Liechtenstein is in the index too.
 *
 * Anything but a sure hit is null, and the call never throws, so a save never fails on it:
 * a `fuzzy` answer (swisstopo found a different street, "Sonnenbergstrasse 12" →
 * "Bergstrasse 12"), no result, a hit outside the box around Switzerland and Liechtenstein,
 * a status other than 200, a timeout, a transport error or a body that is not JSON.
 */
final class SwisstopoGeocoder
{
    public const string PATH = '/rest/services/api/SearchServer';

    public const float LAT_MIN = 45.8;
    public const float LAT_MAX = 47.9;
    public const float LNG_MIN = 5.9;
    public const float LNG_MAX = 10.6;

    public function __construct(
        private readonly HttpClientInterface $swisstopoClient,
    ) {
    }

    public function locate(string $street, string $zip, string $townName): ?GeocodedPoint
    {
        $searchText = trim(preg_replace('/\s+/u', ' ', $street.' '.$zip.' '.$townName) ?? '');

        try {
            $response = $this->swisstopoClient->request('GET', self::PATH, [
                'query' => [
                    'searchText' => $searchText,
                    'type' => 'locations',
                    'origins' => 'address',
                    'sr' => '4326',
                    'limit' => '1',
                ],
            ]);
            if (200 !== $response->getStatusCode()) {
                return null;
            }
            $data = $response->toArray();
        } catch (ExceptionInterface) {
            return null;
        }

        if (filter_var($data['fuzzy'] ?? false, \FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }
        $attrs = $data['results'][0]['attrs'] ?? null;
        if (!\is_array($attrs) || !is_numeric($attrs['lat'] ?? null) || !is_numeric($attrs['lon'] ?? null)) {
            return null;
        }
        $lat = round((float) $attrs['lat'], 6);
        $lng = round((float) $attrs['lon'], 6);
        if ($lat < self::LAT_MIN || $lat > self::LAT_MAX || $lng < self::LNG_MIN || $lng > self::LNG_MAX) {
            return null;
        }
        $label = \is_string($attrs['label'] ?? null) ? trim(strip_tags($attrs['label'])) : $searchText;

        return new GeocodedPoint($lat, $lng, $label);
    }
}
