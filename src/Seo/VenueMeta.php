<?php

declare(strict_types=1);

namespace App\Seo;

use App\Geo\ValueObject\Canton;
use App\Seo\ValueObject\PageMeta;
use App\Seo\ValueObject\VenueFacts;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * SEO-1 for a venue. It claims `place` only with coordinates, the two tags that type carries.
 */
final class VenueMeta
{
    public function __construct(
        private readonly TitleChain $titles,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function for(VenueFacts $facts): PageMeta
    {
        $place = $facts->hasCoordinates();

        return new PageMeta(
            $this->titles->fit($this->patterns($facts), $facts->name, 'venue.title_name'),
            MetaDescription::fit($facts->description),
            $facts->url,
            false,
            $place ? 'place' : 'website',
            $place ? $facts->lat : null,
            $place ? $facts->lng : null,
        );
    }

    /**
     * @return list<array{string, array<string, string>}>
     */
    private function patterns(VenueFacts $facts): array
    {
        $name = ['name' => $facts->name];
        $generic = ['venue.title_generic', $name];
        $bare = ['venue.title_name', $name];
        $canton = $facts->canton;

        if ($facts->hasTown()) {
            $named = $name + ['town' => (string) $facts->town];
            $town = ['venue.title_town', $named];

            if (null === $canton) {
                return [$town, $generic, $bare];
            }

            // Liechtenstein has no two-letter code a reader knows, so it is named in full.
            $label = Canton::LI === $canton ? $canton->trans($this->translator) : strtoupper($canton->value);

            return [['venue.title_town_canton', $named + ['canton_label' => $label]], $town, $generic, $bare];
        }

        if (null !== $canton) {
            return [['venue.title_canton', $name + ['canton' => $canton->trans($this->translator), 'canton_code' => $canton->value]], $generic, $bare];
        }

        return [$generic, $bare];
    }
}
