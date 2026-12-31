<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\Form\VenueTermsData;
use App\Cms\ReadModel\VenueEdit;
use App\Portal\ValueObject\EntryAnswers;
use App\Venues\ValueObject\TermGroup;

/**
 * The screen «Lage»: the main setting. It takes the place of the old one; the location's other settings stay.
 */
final class EntrySettingData implements EntryDraftData
{
    public ?string $mainSetting = null;

    public static function fromAnswers(EntryAnswers $answers): static
    {
        $data = new self();
        $data->mainSetting = $answers->setting;

        return $data;
    }

    public static function fromVenue(VenueEdit $edit): static
    {
        $data = new self();
        $data->mainSetting = $edit->mainTerms[TermGroup::Setting->value] ?? null;

        return $data;
    }

    public function answers(): array
    {
        return ['setting' => $this->mainSetting];
    }

    public function cards(VenueEdit $edit): array
    {
        $card = VenueTermsData::from($edit);
        if (null !== $this->mainSetting) {
            $others = array_diff($card->terms[TermGroup::Setting->value], [$card->mainSetting, $this->mainSetting]);
            $card->terms[TermGroup::Setting->value] = [...array_values($others), $this->mainSetting];
            $card->mainSetting = $this->mainSetting;
        }

        return [$card];
    }
}
