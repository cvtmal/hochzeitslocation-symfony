<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEditTranslation;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The three answers of one locale (#70, R-13: what makes the venue unique, the photo spot, a tip), kept verbatim.
 */
final class VenueLocaleStoryData
{
    public const int MAX_LENGTH = 500;

    #[Assert\Length(max: self::MAX_LENGTH, maxMessage: 'cms.venue.too_long')]
    public ?string $answerUnique = null;

    #[Assert\Length(max: self::MAX_LENGTH, maxMessage: 'cms.venue.too_long')]
    public ?string $answerPhotoSpot = null;

    #[Assert\Length(max: self::MAX_LENGTH, maxMessage: 'cms.venue.too_long')]
    public ?string $answerTip = null;

    public static function from(VenueEditTranslation $translation): self
    {
        $data = new self();
        $data->answerUnique = $translation->answerUnique;
        $data->answerPhotoSpot = $translation->answerPhotoSpot;
        $data->answerTip = $translation->answerTip;

        return $data;
    }

    /**
     * @return array{answerUnique: ?string, answerPhotoSpot: ?string, answerTip: ?string}
     */
    public function toArray(): array
    {
        return [
            'answerUnique' => $this->answerUnique,
            'answerPhotoSpot' => $this->answerPhotoSpot,
            'answerTip' => $this->answerTip,
        ];
    }
}
