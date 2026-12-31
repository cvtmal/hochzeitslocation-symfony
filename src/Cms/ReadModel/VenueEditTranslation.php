<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

/**
 * One `venue_translations` row as the Texte, Merkmale (#96), Adresse (region), Hochzeit, Fragen-und-Video (#70) and Angebot (#79) cards load it,
 * verbatim.
 */
final readonly class VenueEditTranslation
{
    public function __construct(
        public string $locale,
        public string $slug,
        public string $summary,
        public ?string $description,
        public ?string $metaDescription,
        public ?string $parkingText,
        public ?string $region,
        public ?string $ambience,
        public ?string $partyNote,
        public ?string $answerUnique,
        public ?string $answerPhotoSpot,
        public ?string $answerTip,
        public ?string $offerText,
        public ?string $customKind,
        public ?string $languagesOther,
    ) {
    }
}
