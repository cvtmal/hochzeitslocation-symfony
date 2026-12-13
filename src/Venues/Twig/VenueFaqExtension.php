<?php

declare(strict_types=1);

namespace App\Venues\Twig;

use App\Shared\Twig\SwissFormatExtension;
use App\Venues\ReadModel\VenueDetail;
use App\Venues\ValueObject\Access;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\Term;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * `{% set faq = venue_faq(venue) %}` (#69, research D4/D5): the 8 «Location-Profil» questions of the
 * detail page, built from data fields, in plain text. The page, the Markdown twin and `faq_jsonld()`
 * read the same list, so what is visible is what `FAQPage` states. A question appears only when its
 * answer has data; a missing term is unknown, never "nein". Then the venue's own questions
 * (`VenueDetail::$faqEntries`, `venue_faq_entries`, in position order, as entered; empty when the
 * package hides the FAQ). The daylight answer is not part of the list (VenueDetail::daylight(),
 * derived from the rooms since #83).
 */
final class VenueFaqExtension
{
    private const array CEREMONY_SENTENCES = ['civil_ceremony', 'free_ceremony', 'free_ceremony_outdoor'];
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
            [$this->translator->trans('detail.faq.question.overnight', $name, 'venues'), $this->overnight($venue)],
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
        foreach ($venue->faqEntries as $entry) {
            $faq[] = ['question' => $entry->question, 'answer' => $entry->answer];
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
     * The tick `amenity.overnight`, with the number of rooms when it is known (#83). A number without
     * the tick cannot be stored (the card and the import add or require it); it still answers.
     *
     * @return list<string>
     */
    private function overnight(VenueDetail $venue): array
    {
        $rooms = $venue->wedding->overnightRooms;

        return match (true) {
            null !== $rooms => [$this->translator->trans('detail.faq.overnight_rooms', ['count' => $this->number($rooms)], 'venues')],
            $this->hasTerm($venue->wedding->amenities, 'overnight') => [$this->translator->trans('detail.faq.overnight', [], 'venues')],
            default => [],
        };
    }

    /**
     * From `catering` alone (#83): the ticks own_kitchen, catering_available and external_caterers and
     * the old FAQ answer were merged into it.
     *
     * @return list<string>
     */
    private function catering(VenueDetail $venue): array
    {
        return match ($venue->wedding->catering) {
            Catering::InHouse => [$this->translator->trans('detail.faq.catering.in_house', [], 'venues')],
            Catering::InHouseOrOwn => [$this->translator->trans('detail.faq.catering.in_house_or_own', [], 'venues')],
            Catering::OwnOnly => [$this->translator->trans('detail.faq.catering.own_only', [], 'venues')],
            Catering::FixedPartner => [$this->translator->trans('detail.faq.catering.fixed_partner', [], 'venues')],
            null => [],
        };
    }

    /**
     * The tick `amenity.parking` (#83 merged parking_area into it), the number of spaces and whether
     * parking is free, then the parking text. Without tick and number only the text answers.
     *
     * @return list<string>
     */
    private function parking(VenueDetail $venue): array
    {
        $wedding = $venue->wedding;
        $spaces = $wedding->parkingSpaces;
        $text = $venue->parkingText;
        if (null === $spaces && !$this->hasTerm($wedding->amenities, 'parking')) {
            return null === $text ? [] : [$text];
        }
        if (null === $spaces && null === $wedding->parkingFree) {
            return [null === $text
                ? $this->translator->trans('detail.faq.parking.term', [], 'venues')
                : $this->translator->trans('detail.faq.parking.term_and_text', ['text' => $text], 'venues')];
        }

        $sentences = [null === $spaces
            ? $this->translator->trans('detail.faq.parking.term', [], 'venues')
            : $this->translator->trans('detail.faq.parking.spaces', ['n' => $spaces, 'count' => $this->number($spaces)], 'venues')];
        if (true === $wedding->parkingFree) {
            $sentences[] = $this->translator->trans('detail.faq.parking.free', [], 'venues');
        } elseif (false === $wedding->parkingFree) {
            $sentences[] = $this->translator->trans('detail.faq.parking.paid', [], 'venues');
        }
        if (null !== $text) {
            $sentences[] = $text;
        }

        return $sentences;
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
