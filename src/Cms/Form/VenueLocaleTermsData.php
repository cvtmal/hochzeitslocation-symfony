<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEditTranslation;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The Merkmale card's text of one locale (#96): the venue's own name for the Haupt-Art «Besondere Location».
 */
final class VenueLocaleTermsData
{
    #[Assert\Length(max: 60, maxMessage: 'cms.venue.too_long')]
    public ?string $customKind = null;

    public static function from(VenueEditTranslation $translation): self
    {
        $data = new self();
        $data->customKind = $translation->customKind;

        return $data;
    }
}
