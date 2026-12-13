<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Shared\Validator\CleanText;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * "Location hinzufügen" on Die schönsten (#81): the venue id the combobox submits and the
 * entry's text. The limit equals AddCuratedListEntryHandler's, counted on the trimmed text as
 * the handler counts, so a long text is a 422 on its field before the handler sees it.
 */
final class CuratedListAddData
{
    public const int MAX_TEXT_LENGTH = 2000;

    #[Assert\NotBlank(message: 'cms.curated.venue.required')]
    #[CleanText]
    #[Assert\Uuid(message: 'cms.curated.venue.required', normalizer: 'mb_scrub')]
    public ?string $venue = null;

    #[Assert\NotBlank(message: 'cms.curated.text.required', normalizer: 'trim')]
    #[Assert\Length(max: self::MAX_TEXT_LENGTH, maxMessage: 'cms.curated.too_long', normalizer: 'trim')]
    public ?string $text = null;
}
