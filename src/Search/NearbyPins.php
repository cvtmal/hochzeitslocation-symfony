<?php

declare(strict_types=1);

namespace App\Search;

use App\Media\ValueObject\ImageFormat;
use App\Search\ReadModel\NearbyVenue;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The pins of a map as JSON, for the near-me page's `data-near-me-pins` attribute (#52), which Twig escapes, and for
 * `/_search/pins` (GH-98):
 * `[{"a": lat, "o": lng, "t": package, "v": [{"n": name, "u": url, "p": place, "k": "4 km", "f": photo}]}]`.
 * Venues of one package on one point (rounded to 4 dp, about 11 m: several share a town centre)
 * are one pin, in the order given; venues of different packages on one point are separate pins,
 * so the map can draw each in its package's style (#73 D3). `k` only with a distance, `f` (the
 * cover's smallest WebP, else JPEG) only with a photo. Short keys keep the 400-venue page small.
 */
final class NearbyPins
{
    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * Whole km, at least 1. The value stays below 1,000, so it needs no group separator.
     */
    public static function km(float $distanceKm): int
    {
        return max(1, (int) round($distanceKm));
    }

    /**
     * @param list<NearbyVenue> $venues
     */
    public function json(array $venues, string $locale): string
    {
        $pins = [];
        foreach ($venues as $venue) {
            $lat = round($venue->lat, 4);
            $lng = round($venue->lng, 4);
            $package = $venue->package->value;
            $key = \sprintf('%.4f,%.4f,%s', $lat, $lng, $package);

            $entry = [
                'n' => $venue->name,
                'u' => $this->urls->generate('venue_show', ['slug' => $venue->slug]),
                'p' => $venue->place->isKnown() ? $venue->place->trans($this->translator, $locale) : '',
            ];
            if (null !== $venue->distanceKm) {
                $entry['k'] = $this->translator->trans('nearby.distance', ['km' => (string) self::km($venue->distanceKm)], 'search', $locale);
            }

            $photo = $venue->photo;
            if (null !== $photo) {
                $format = $photo->variants->has(ImageFormat::Webp) ? ImageFormat::Webp : ImageFormat::Jpeg;
                $entry['f'] = $photo->url($photo->variants->smallest(), $format);
            }

            $pins[$key] ??= ['a' => $lat, 'o' => $lng, 't' => $package, 'v' => []];
            $pins[$key]['v'][] = $entry;
        }

        return json_encode(array_values($pins), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }
}
