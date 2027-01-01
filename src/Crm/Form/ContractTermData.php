<?php

declare(strict_types=1);

namespace App\Crm\Form;

use App\Crm\ValueObject\TaskDueDate;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The dialog «Laufzeit ändern» (S39): the date fields' strings, '' for an emptied one. The two `expected` are the dates
 * the page showed (D17-b).
 */
final class ContractTermData
{
    #[Assert\Regex(pattern: TaskDueDate::SHAPE, message: 'crm.property.date')]
    public ?string $startOn = null;

    #[Assert\Regex(pattern: TaskDueDate::SHAPE, message: 'crm.property.date')]
    public ?string $endOn = null;

    public ?string $expectedStartOn = null;

    public ?string $expectedEndOn = null;
}
