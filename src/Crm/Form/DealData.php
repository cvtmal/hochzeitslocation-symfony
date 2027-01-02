<?php

declare(strict_types=1);

namespace App\Crm\Form;

use App\Crm\Command\CreateDeal;
use App\Shared\Validator\CleanText;
use App\Venues\ValueObject\Package;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * "Deal starten": the Location, and as far as they are known the package and the price before VAT. On a Location's pages the Location is set before
 * the form is built and is no field.
 */
final class DealData
{
    #[Assert\NotNull(message: 'crm.deal.company')]
    #[CleanText]
    #[Assert\Uuid(message: 'crm.deal.company', normalizer: 'mb_scrub')]
    public ?string $company = null;

    public ?Package $package = null;

    public ?int $amount = null;

    public function toCommand(string $id, string $starterId): CreateDeal
    {
        if (null === $this->company) {
            throw new \LogicException('The form validates before the command is built.');
        }

        return new CreateDeal($id, $this->company, $this->package, $this->amount, $starterId);
    }
}
