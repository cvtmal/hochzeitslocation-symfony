<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\Form\VenueBillingData;
use App\Cms\ReadModel\VenueEdit;
use App\Portal\ValueObject\BillingAddress;
use App\Venues\ValueObject\TownText;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Who gets the invoice of an order (#131). Every field is required, because an invoice without an address cannot be
 * written. No length is above the columns of `venues` and `billing_invoices`, and a comma would split the address
 * elsewhere than here (`BillingAddress`).
 */
final class OrderBillingData
{
    private const string ONE_PART = '/\A[^,\r\n]*\z/';

    #[Assert\NotBlank(message: 'portal.order.required', normalizer: 'mb_trim')]
    #[Assert\Length(max: 150, maxMessage: 'cms.venue.too_long')]
    public ?string $company = null;

    #[Assert\NotBlank(message: 'portal.order.required', normalizer: 'mb_trim')]
    #[Assert\Length(max: 150, maxMessage: 'cms.venue.too_long')]
    #[Assert\Regex(pattern: self::ONE_PART, message: 'portal.order.comma', normalizer: 'mb_scrub')]
    public ?string $street = null;

    #[Assert\NotBlank(message: 'portal.order.required', normalizer: 'mb_trim')]
    #[Assert\Regex(pattern: '/\A\d{4,5}\z/', message: 'portal.order.postcode', normalizer: 'mb_scrub')]
    public ?string $postcode = null;

    #[Assert\NotBlank(message: 'portal.order.required', normalizer: 'mb_trim')]
    #[Assert\Length(max: 100, maxMessage: 'cms.venue.too_long')]
    #[Assert\Regex(pattern: self::ONE_PART, message: 'portal.order.comma', normalizer: 'mb_scrub')]
    public ?string $town = null;

    /**
     * The stored billing address when it can be split, else the location's own.
     */
    public static function fromVenue(VenueEdit $edit): self
    {
        $stored = BillingAddress::parse($edit->billingAddress ?? '');
        $town = TownText::parse($edit->town ?? '');

        $data = new self();
        $data->company = $edit->legalName;
        $data->street = $stored->street ?? $edit->header->street;
        $data->postcode = $stored->postcode ?? $town?->zip;
        $data->town = $stored->town ?? $town?->name;

        return $data;
    }

    /**
     * The venue's card «Rechnung» with these values. A stored text that says the same address stays as it is, because
     * it can hold a line more.
     */
    public function card(VenueEdit $edit): VenueBillingData
    {
        $address = new BillingAddress((string) $this->street, (string) $this->postcode, (string) $this->town);

        $card = VenueBillingData::from($edit);
        $card->legalName = $this->company;
        if ($address != BillingAddress::parse($edit->billingAddress ?? '')) {
            $card->billingAddress = $address->text();
        }

        return $card;
    }
}
