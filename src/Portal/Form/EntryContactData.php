<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\Form\VenueContactData;
use App\Cms\ReadModel\VenueEdit;
use App\Venues\ValueObject\ContactSalutation;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The screen «Gastgeber und Kontakt», with the rules of the editor's card (`VenueContactData`). Instagram is not asked.
 */
final class EntryContactData implements EntryScreenData
{
    public ?ContactSalutation $salutation = null;

    #[Assert\Length(max: 150, maxMessage: 'cms.venue.too_long')]
    public ?string $contactPerson = null;

    #[Assert\Sequentially(constraints: [
        new Assert\Email(message: 'cms.venue.email.invalid', mode: Assert\Email::VALIDATION_MODE_STRICT, normalizer: 'mb_scrub'),
        new Assert\Regex(pattern: VenueContactData::EMAIL_SHAPE, message: 'cms.venue.email.invalid', normalizer: 'mb_scrub'),
    ])]
    #[Assert\Length(max: 254, maxMessage: 'cms.venue.too_long')]
    public ?string $inquiryEmail = null;

    public ?string $phone = null;

    #[Assert\Length(max: 500, maxMessage: 'cms.venue.too_long')]
    #[Assert\Regex(pattern: '/\Ahttps?:\/\//', message: 'cms.venue.website.scheme', normalizer: 'mb_scrub')]
    public ?string $website = null;

    public static function fromVenue(VenueEdit $edit): static
    {
        $data = new self();
        $data->salutation = $edit->contactSalutation;
        $data->contactPerson = $edit->contactPerson;
        $data->inquiryEmail = $edit->inquiryEmail;
        $data->phone = $edit->phone;
        $data->website = $edit->website;

        return $data;
    }

    public function cards(VenueEdit $edit): array
    {
        $card = VenueContactData::from($edit);
        $card->salutation = $this->salutation;
        $card->contactPerson = $this->contactPerson;
        $card->inquiryEmail = $this->inquiryEmail;
        $card->phone = $this->phone;
        $card->website = $this->website;

        return [$card];
    }
}
