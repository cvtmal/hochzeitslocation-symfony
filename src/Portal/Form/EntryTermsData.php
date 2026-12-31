<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\Form\VenueTermsData;
use App\Cms\Form\VenueWeddingData;
use App\Cms\ReadModel\VenueEdit;
use App\Cms\ValueObject\TriState;
use App\Venues\ValueObject\TermGroup;

/**
 * The chip screens Trauung, Ausstattung, Essen and Stil (#100). It holds every group of both cards, because a card's
 * command replaces all its groups; the form binds only the groups of its screen, the others go back as loaded.
 */
final class EntryTermsData implements EntryScreenData
{
    /** @var array<string, list<string>> TermGroup value → selected codes */
    public array $terms = [];

    public static function fromVenue(VenueEdit $edit): static
    {
        $data = new self();
        $data->terms = VenueWeddingData::from($edit)->terms + VenueTermsData::from($edit)->terms;

        return $data;
    }

    public function cards(VenueEdit $edit): array
    {
        $wedding = VenueWeddingData::from($edit);
        $before = $wedding->terms[TermGroup::Amenity->value];
        $wedding->terms = array_replace($wedding->terms, array_intersect_key($this->terms, $wedding->terms));

        // The handler ticks a term again whose number is still there, so the number goes with its tick.
        $gone = array_diff($before, $wedding->terms[TermGroup::Amenity->value]);
        if (\in_array('corkage', $gone, true)) {
            $wedding->corkageChf = null;
        }
        if (\in_array('overnight', $gone, true)) {
            $wedding->overnightRooms = null;
        }
        if (\in_array('parking', $gone, true)) {
            $wedding->parkingSpaces = null;
            $wedding->parkingFree = TriState::Unknown;
        }

        $features = VenueTermsData::from($edit);
        $features->terms = array_replace($features->terms, array_intersect_key($this->terms, $features->terms));

        return [$wedding, $features];
    }
}
