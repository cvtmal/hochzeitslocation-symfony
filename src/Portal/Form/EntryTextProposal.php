<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Shared\Twig\SwissFormatExtension;
use App\Venues\ValueObject\TermGroup;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The text proposed while the short text is empty (R-79), from Art, Lage, Stil and the guest number.
 */
final readonly class EntryTextProposal
{
    private const int MAX = 160;

    public function __construct(
        private TranslatorInterface $translator,
        private SwissFormatExtension $format,
    ) {
    }

    /**
     * @return string|null null when not even the first sentence fits
     */
    public function forVenue(VenueEdit $edit): ?string
    {
        $words = $this->words($edit);
        $sentence = $this->portal(null === $words ? 'sentence' : 'sentence_words', [
            'name' => $edit->header->name,
            'place' => $this->place($edit),
            'words' => $words,
        ]);
        $full = $sentence.' '.$this->portal('guests', ['guests' => $this->format->number($edit->capacityMax)]);

        foreach ([$full, $sentence] as $text) {
            if (mb_strlen($text) <= self::MAX) {
                return $text;
            }
        }

        return null;
    }

    private function place(VenueEdit $edit): string
    {
        $kind = $edit->mainKind?->value;
        $place = $this->portal('kind', [
            'kind' => $kind ?? 'none',
            'label' => null === $kind ? '' : $this->translator->trans('term.kind_singular.'.$kind, [], 'venues'),
        ]);
        $setting = $edit->mainTerms[TermGroup::Setting->value] ?? null;

        return null === $setting ? $place : $place.' '.$this->translator->trans('term.setting_locative.'.$setting, [], 'venues');
    }

    private function words(VenueEdit $edit): ?string
    {
        $words = array_map(
            fn (string $code): string => mb_strtolower($this->translator->trans('term.style.'.$code, [], 'venues')),
            \array_slice($edit->terms[TermGroup::Style->value] ?? [], 0, EntryTermsType::MAX_STYLES),
        );

        return match (\count($words)) {
            0 => null,
            1 => $words[0],
            2 => $this->portal('words_two', ['first' => $words[0], 'second' => $words[1]]),
            default => $this->portal('words_three', ['first' => $words[0], 'second' => $words[1], 'third' => $words[2]]),
        };
    }

    /**
     * @param array<string, string|null> $parameters
     */
    private function portal(string $key, array $parameters): string
    {
        return $this->translator->trans('entry.proposal.'.$key, $parameters, 'portal');
    }
}
