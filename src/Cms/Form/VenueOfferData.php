<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Venues\Command\ChangeVenueOffer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Angebot (#79, «Angebot Nebensaison / Freitag»): the days the offer runs, `Y-m-d`, either end open, and its
 * text per locale that has a row (the handler writes no other), at most 160 characters
 * (`venue_translations.offer_text`). A first day after the last is the handler's refusal
 * (`VenueRuleViolation::offerPeriod()`, on `offerUntil`).
 */
final class VenueOfferData implements VenueCardData
{
    use CarriesLoadedAt;

    /** `Y-m-d` */
    public ?string $offerFrom = null;

    /** `Y-m-d` */
    public ?string $offerUntil = null;

    /** @var array<string, string|null> locale → offer text */
    #[Assert\All(constraints: [new Assert\Length(max: 160, maxMessage: 'cms.venue.too_long')])]
    public array $offerTexts = [];

    public static function from(VenueEdit $edit): static
    {
        $data = new self();
        $data->loadedAt = $edit->loadedAt;
        $data->offerFrom = $edit->offerFrom;
        $data->offerUntil = $edit->offerUntil;
        foreach ($edit->translations as $locale => $translation) {
            $data->offerTexts[$locale] = $translation->offerText;
        }

        return $data;
    }

    public function toCommand(int $venueNumber, VenueEdit $edit, array $changedFields): ChangeVenueOffer
    {
        return new ChangeVenueOffer($venueNumber, $this->token(), $changedFields, $this->offerFrom, $this->offerUntil, $this->offerTexts);
    }
}
