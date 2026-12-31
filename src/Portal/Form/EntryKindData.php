<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\Form\VenueTermsData;
use App\Cms\ReadModel\VenueEdit;
use App\Portal\ValueObject\EntryAnswers;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;

/**
 * The screen «Art»: the Haupt-Art. One that was a weitere Art so far leaves that list, and the free kind (#96) goes
 * with «Besondere Location» only, so any other Haupt-Art drops it.
 */
final class EntryKindData implements EntryDraftData
{
    public ?VenueKind $mainKind = null;

    public static function fromAnswers(EntryAnswers $answers): static
    {
        $data = new self();
        $data->mainKind = $answers->kind;

        return $data;
    }

    public static function fromVenue(VenueEdit $edit): static
    {
        $data = new self();
        $data->mainKind = $edit->mainKind;

        return $data;
    }

    public function answers(): array
    {
        return ['kind' => $this->mainKind?->value];
    }

    public function cards(VenueEdit $edit): array
    {
        $card = VenueTermsData::from($edit);
        if (null !== $this->mainKind) {
            $card->mainKind = $this->mainKind;
            $card->terms[TermGroup::Kind->value] = array_values(array_diff($card->terms[TermGroup::Kind->value], [$this->mainKind->value]));
            if (VenueKind::Special !== $this->mainKind) {
                foreach ($card->texts as $texts) {
                    $texts->customKind = null;
                }
            }
        }

        return [$card];
    }
}
