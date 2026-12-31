<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\Form\VenueTextsData;
use App\Cms\ReadModel\VenueEdit;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The screen «Text»: the German short text. The flow makes German locations only, so the row always exists.
 */
final class EntryTextData implements EntryScreenData
{
    private const string LOCALE = 'de';

    #[Assert\Length(max: 160, maxMessage: 'cms.venue.too_long')]
    public ?string $summary = null;

    public static function fromVenue(VenueEdit $edit): static
    {
        $data = new self();
        $data->summary = $edit->translation(self::LOCALE)?->summary;

        return $data;
    }

    public function cards(VenueEdit $edit): array
    {
        $card = VenueTextsData::from($edit);
        $card->texts[self::LOCALE]->summary = $this->summary;

        return [$card];
    }
}
