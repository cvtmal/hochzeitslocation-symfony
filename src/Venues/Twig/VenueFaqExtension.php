<?php

declare(strict_types=1);

namespace App\Venues\Twig;

use App\Shared\Twig\SwissFormatExtension;
use App\Venues\ReadModel\VenueDetail;
use App\Venues\ValueObject\Access;
use App\Venues\ValueObject\OwnCatering;
use App\Venues\ValueObject\Term;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * `{% set faq = venue_faq(venue) %}` (#69, research D4/D5): the 8 «Location-Profil» questions of the
 * detail page, built from data fields, in plain text. The page, the Markdown twin and `faq_jsonld()`
 * read the same list, so what is visible is what `FAQPage` states. A question appears only when its
 * answer has data; a missing term is unknown, never "nein". The daylight answer is not one of the 8.
 */
final class VenueFaqExtension
{
    private const array CEREMONY_SENTENCES = ['civil_ceremony', 'free_ceremony'];
    private const array CEREMONY_PLACES = ['registry_office', 'chapel', 'church_nearby'];

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly SwissFormatExtension $format,
    ) {
    }

    /**
     * @return list<array{question: string, answer: string}>
     */
    #[AsTwigFunction('venue_faq')]
    public function faq(VenueDetail $venue): array
    {
        $name = ['name' => $venue->name];
        // Literal keys and domain, so `debug:translation` (TranslationCompletenessTest) sees every one.
        $questions = [
            [$this->translator->trans('detail.faq.question.guests', $name, 'venues'), $this->guests($venue)],
            [$this->translator->trans('detail.faq.question.where', $name, 'venues'), $this->where($venue)],
            [$this->translator->trans('detail.faq.question.ceremony', $name, 'venues'), $this->ceremony($venue)],
            [$this->translator->trans('detail.faq.question.curfew', $name, 'venues'), $this->curfew($venue)],
            [$this->translator->trans('detail.faq.question.overnight', $name, 'venues'), $this->hasTerm($venue->wedding->amenities, 'overnight') ? [$this->translator->trans('detail.faq.overnight', [], 'venues')] : []],
            [$this->translator->trans('detail.faq.question.cost', $name, 'venues'), null === $venue->wedding->priceLevel ? [] : [$this->translator->trans('detail.faq.cost', ['level' => $venue->wedding->priceLevel->trans($this->translator)], 'venues')]],
            [$this->translator->trans('detail.faq.question.catering', $name, 'venues'), $this->catering($venue)],
            [$this->translator->trans('detail.faq.question.parking', $name, 'venues'), $this->parking($venue)],
        ];

        $faq = [];
        foreach ($questions as [$question, $sentences]) {
            if ([] !== $sentences) {
                $faq[] = ['question' => $question, 'answer' => implode(' ', $sentences)];
            }
        }

        return $faq;
    }

    /**
     * @return list<string>
     */
    private function guests(VenueDetail $venue): array
    {
        $min = $venue->capacityMin;
        $sentences = [null === $min || $min >= $venue->capacityMax
            ? $this->translator->trans('detail.faq.guests.max', ['max' => $this->number($venue->capacityMax)], 'venues')
            : $this->translator->trans('detail.faq.guests.range', ['min' => $this->number($min), 'max' => $this->number($venue->capacityMax)], 'venues')];
        if (null !== $venue->wedding->capacitySeated) {
            $sentences[] = $this->translator->trans('detail.faq.guests.seated', ['count' => $this->number($venue->wedding->capacitySeated)], 'venues');
        }
        if (null !== $venue->wedding->capacityStanding) {
            $sentences[] = $this->translator->trans('detail.faq.guests.standing', ['count' => $this->number($venue->wedding->capacityStanding)], 'venues');
        }

        return $sentences;
    }

    /**
     * @return list<string>
     */
    private function where(VenueDetail $venue): array
    {
        $sentences = [];
        $town = $venue->place->townName;
        if (null !== $town) {
            $sentences[] = match (true) {
                null === $venue->zip => $this->translator->trans('detail.faq.where.town', ['town' => $town], 'venues'),
                null === $venue->street => $this->translator->trans('detail.faq.where.address_no_street', ['zip' => $venue->zip, 'town' => $town], 'venues'),
                default => $this->translator->trans('detail.faq.where.address', ['street' => $venue->street, 'zip' => $venue->zip, 'town' => $town], 'venues'),
            };
        }
        $canton = $venue->place->canton;
        if (null !== $canton) {
            $sentences[] = $this->sentence($this->translator->trans('place.canton', [
                'canton' => $canton->trans($this->translator),
                'canton_code' => $canton->value,
            ], 'venues'));
        }
        if ([] !== $venue->regionNames) {
            $sentences[] = $this->translator->trans('detail.faq.where.regions', ['count' => \count($venue->regionNames), 'names' => implode(', ', $venue->regionNames)], 'venues');
        }
        foreach ($venue->distances as $distance) {
            if (Access::Station === $distance->access) {
                $sentences[] = $this->sentence($this->translator->trans(
                    'detail.location.station'.(null === $distance->name ? '_unnamed' : ''),
                    ['km' => $this->format->number($distance->km, 1), 'name' => $distance->name],
                    'venues',
                ));
            }
        }

        return $sentences;
    }

    /**
     * @return list<string>
     */
    private function ceremony(VenueDetail $venue): array
    {
        $sentences = [];
        $places = [];
        foreach ($venue->wedding->ceremony as $term) {
            if (\in_array($term->code, self::CEREMONY_SENTENCES, true)) {
                $sentences[] = $this->sentence($term->trans($this->translator));
            } elseif (\in_array($term->code, self::CEREMONY_PLACES, true)) {
                $places[] = $term->trans($this->translator);
            }
        }
        if ([] !== $places) {
            $sentences[] = $this->translator->trans('detail.faq.ceremony.places', ['labels' => implode(', ', $places)], 'venues');
        }

        return $sentences;
    }

    /**
     * @return list<string>
     */
    private function curfew(VenueDetail $venue): array
    {
        $wedding = $venue->wedding;

        return match (true) {
            null === $wedding->hasCurfew => [],
            false === $wedding->hasCurfew => [$this->sentence($this->translator->trans('detail.wedding.no_curfew', [], 'venues'))],
            null === $wedding->curfewAt => [$this->sentence($this->translator->trans('detail.wedding.curfew_unknown_time', [], 'venues'))],
            default => [$this->sentence($this->translator->trans('detail.wedding.curfew_at', ['time' => $wedding->curfewAt], 'venues'))],
        };
    }

    /**
     * @return list<string>
     */
    private function catering(VenueDetail $venue): array
    {
        return match (true) {
            OwnCatering::Allowed === $venue->ownCatering => [$this->translator->trans('detail.faq.catering.allowed', [], 'venues')],
            OwnCatering::FixedCaterer === $venue->ownCatering => [$this->translator->trans('detail.faq.catering.fixed_caterer', [], 'venues')],
            $this->hasTerm($venue->wedding->amenities, 'external_caterers') => [$this->translator->trans('detail.faq.catering.external', [], 'venues')],
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    private function parking(VenueDetail $venue): array
    {
        $term = $this->hasTerm($venue->wedding->amenities, 'parking') || $this->hasTerm($venue->wedding->amenities, 'parking_area');
        $text = $venue->parkingText;

        return match (true) {
            $term && null !== $text => [$this->translator->trans('detail.faq.parking.term_and_text', ['text' => $text], 'venues')],
            $term => [$this->translator->trans('detail.faq.parking.term', [], 'venues')],
            null !== $text => [$text],
            default => [],
        };
    }

    /**
     * @param list<Term> $terms
     */
    private function hasTerm(array $terms, string $code): bool
    {
        foreach ($terms as $term) {
            if ($term->code === $code) {
                return true;
            }
        }

        return false;
    }

    private function number(int $value): string
    {
        return $this->format->number($value);
    }

    private function sentence(string $text): string
    {
        return $this->translator->trans('detail.faq.sentence', ['text' => $text], 'venues');
    }
}
