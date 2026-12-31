<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEditTranslation;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The Hochzeit card's texts of one locale (#31), kept verbatim. #83 removed the capacity note and the opening hours.
 */
final class VenueLocaleWeddingData
{
    #[Assert\Length(max: 60, maxMessage: 'cms.venue.too_long')]
    public ?string $ambience = null;

    #[Assert\Length(max: 250, maxMessage: 'cms.venue.too_long')]
    public ?string $partyNote = null;

    #[Assert\Length(max: 120, maxMessage: 'cms.venue.too_long')]
    public ?string $languagesOther = null;

    public static function from(VenueEditTranslation $translation): self
    {
        $data = new self();
        $data->ambience = $translation->ambience;
        $data->partyNote = $translation->partyNote;
        $data->languagesOther = $translation->languagesOther;

        return $data;
    }

    /**
     * @return array{ambience: ?string, partyNote: ?string, languagesOther: ?string}
     */
    public function toArray(): array
    {
        return [
            'ambience' => $this->ambience,
            'partyNote' => $this->partyNote,
            'languagesOther' => $this->languagesOther,
        ];
    }
}
