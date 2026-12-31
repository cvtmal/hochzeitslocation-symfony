<?php

declare(strict_types=1);

namespace App\Seo;

use App\Seo\ValueObject\VenueDescriptionFacts;
use App\Shared\Twig\SwissFormatExtension;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The meta description of a venue without a stored one (#89): one sentence from its facts by the fixed pattern of
 * R-62, 120 to 155 characters where the facts and the short text allow it (R-63). A missing fact is left out.
 */
final class VenueDescription
{
    private const int MIN = 120;
    private const int MAX_HIGHLIGHTS = 2;

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly SwissFormatExtension $format,
    ) {
    }

    public function build(VenueDescriptionFacts $facts): string
    {
        $setting = $this->setting($facts);
        $highlights = $this->highlights($facts);
        $sentence = $this->sentence($facts, $setting, $highlights);
        $full = $sentence.' '.$this->seo('closing');

        if (mb_strlen($full) < self::MIN) {
            $summary = trim((string) preg_replace('/\s+/u', ' ', $facts->summary));
            $filled = trim($full.' '.$summary);

            return mb_strlen($filled) <= MetaDescription::MAX ? $filled : MetaDescription::fit($sentence.' '.$summary, self::MIN);
        }

        foreach ([
            $full,
            $sentence,
            $this->sentence($facts, $setting, \array_slice($highlights, 0, 1)),
            $this->sentence($facts, $setting, []),
            $this->sentence($facts, null, []),
        ] as $text) {
            if (mb_strlen($text) <= MetaDescription::MAX) {
                return $text;
            }
        }

        return MetaDescription::fit($text, self::MIN);
    }

    /**
     * @param list<string> $highlights at most MAX_HIGHLIGHTS
     */
    private function sentence(VenueDescriptionFacts $facts, ?string $setting, array $highlights): string
    {
        $kind = null === $facts->kind
            ? $this->seo('kind')
            : $this->translator->trans('term.kind_singular.'.$facts->kind->value, [], 'venues');
        $guests = null === $facts->guests ? null : $this->seo('guests', ['guests' => $this->format->number($facts->guests)]);
        $parts = [
            'venue' => self::join($facts->name, $this->place($facts)),
            'facts' => self::join($kind, $setting, $guests),
        ];

        return match (\count($highlights)) {
            0 => $this->seo('sentence', $parts),
            1 => $this->seo('sentence_highlights', $parts + ['highlights' => $this->seo('highlight_one', ['first' => $highlights[0]])]),
            default => $this->seo('sentence_highlights', $parts + ['highlights' => $this->seo('highlight_two', ['first' => $highlights[0], 'second' => $highlights[1]])]),
        };
    }

    private function place(VenueDescriptionFacts $facts): ?string
    {
        if (null !== $facts->town && '' !== $facts->town) {
            return $this->seo('town', ['town' => $facts->town]);
        }

        return null === $facts->canton
            ? null
            : $this->seo('canton', ['canton_code' => $facts->canton->value, 'canton' => $facts->canton->trans($this->translator)]);
    }

    /**
     * The venue's lake, else its area when the catalogue has a phrase for it, else the main Lage.
     */
    private function setting(VenueDescriptionFacts $facts): ?string
    {
        $region = $facts->snippet->regionSlug;
        if (null !== $region) {
            if ($facts->snippet->regionIsLake) {
                return $this->seo('lake', ['name' => (string) $facts->snippet->regionName]);
            }
            $catalogue = $this->translator instanceof TranslatorBagInterface ? $this->translator->getCatalogue() : null;
            if (true === $catalogue?->has('venue.description.region.'.$region, 'seo')) {
                return $this->seo('region.'.$region);
            }
        }

        return null === $facts->setting ? null : $this->translator->trans('term.setting_locative.'.$facts->setting, [], 'venues');
    }

    /**
     * @return list<string>
     */
    private function highlights(VenueDescriptionFacts $facts): array
    {
        $present = array_keys(array_filter([
            'free_ceremony' => $facts->snippet->freeCeremony,
            'outdoors' => $facts->snippet->outdoors,
            'overnight' => $facts->snippet->overnight,
            'garden' => $facts->snippet->garden,
        ]));

        return array_map(fn (string $code): string => $this->seo('highlight.'.$code), \array_slice($present, 0, self::MAX_HIGHLIGHTS));
    }

    /**
     * @param array<string, string> $parameters
     */
    private function seo(string $key, array $parameters = []): string
    {
        return $this->translator->trans('venue.description.'.$key, $parameters, 'seo');
    }

    private static function join(?string ...$parts): string
    {
        return implode(' ', array_filter($parts, static fn (?string $part): bool => null !== $part));
    }
}
