<?php

declare(strict_types=1);

namespace App\Crm\Form;

use App\Venues\ValueObject\Package;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The deal page's dialog «Gewonnen» (S39). `expected` is the stage the page showed (D17-b).
 */
final class DealWinData
{
    #[Assert\NotNull(message: 'crm.deal.package')]
    public ?Package $package = null;

    #[Assert\NotNull(message: 'crm.property.required')]
    public ?int $amount = null;

    #[Assert\NotBlank(message: 'crm.property.required')]
    public ?string $expected = null;
}
