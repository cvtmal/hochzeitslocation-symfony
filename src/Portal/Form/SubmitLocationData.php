<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\ReadModel\VenueEdit;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The form of the Übersicht: the rights confirmation (#45, S16), whose time the handler stores, and with a paid package
 * the order (#131).
 */
final class SubmitLocationData implements EntryScreenData
{
    #[Assert\IsTrue(message: 'portal.onboarding.rights_required')]
    public bool $rights = false;

    /** The price the page showed, in Rappen, 0 for Gratis: nobody orders at a price they have not seen. */
    public ?string $amount = null;

    /** Null for Gratis, which needs no invoice. */
    #[Assert\Valid]
    public ?OrderBillingData $billing = null;

    public static function fromVenue(VenueEdit $edit): static
    {
        $data = new self();
        $data->billing = OrderBillingData::fromVenue($edit);

        return $data;
    }

    public function cards(VenueEdit $edit): array
    {
        return null === $this->billing ? [] : [$this->billing->card($edit)];
    }
}
