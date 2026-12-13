<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Venues\Command\ChangeVenueBilling;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Rechnung (#79): the legal company name and the billing address, for invoices only and never on a public
 * page. The lengths are the columns' (`venues.legal_name` 150, `venues.billing_address` 500).
 */
final class VenueBillingData implements VenueCardData
{
    use CarriesLoadedAt;

    #[Assert\Length(max: 150, maxMessage: 'cms.venue.too_long')]
    public ?string $legalName = null;

    #[Assert\Length(max: 500, maxMessage: 'cms.venue.too_long')]
    public ?string $billingAddress = null;

    public static function from(VenueEdit $edit): static
    {
        $data = new self();
        $data->loadedAt = $edit->loadedAt;
        $data->legalName = $edit->legalName;
        $data->billingAddress = $edit->billingAddress;

        return $data;
    }

    public function toCommand(int $venueNumber, VenueEdit $edit, array $changedFields): ChangeVenueBilling
    {
        return new ChangeVenueBilling($venueNumber, $this->token(), $changedFields, $this->legalName, $this->billingAddress);
    }
}
