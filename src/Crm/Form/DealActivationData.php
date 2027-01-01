<?php

declare(strict_types=1);

namespace App\Crm\Form;

use App\Crm\ValueObject\ContractPeriod;
use App\Crm\ValueObject\TaskDueDate;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The dialog «Paket aktivieren» (S39). `startOn` is the date field's string, `expected` the package the Eintrag had on
 * the page (D17-b).
 */
final class DealActivationData
{
    #[Assert\NotBlank(message: 'crm.property.date')]
    #[Assert\Regex(pattern: TaskDueDate::SHAPE, message: 'crm.property.date')]
    public ?string $startOn = null;

    #[Assert\NotNull(message: 'crm.deal.months')]
    #[Assert\Range(notInRangeMessage: 'crm.deal.months', min: ContractPeriod::MIN_MONTHS, max: ContractPeriod::MAX_MONTHS)]
    public ?int $months = ContractPeriod::DEFAULT_MONTHS;

    #[Assert\NotBlank(message: 'crm.property.required')]
    public ?string $expected = null;
}
