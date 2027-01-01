<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

enum InvoiceState
{
    case Draft;
    case Open;
    case PartlyPaid;
    case Paid;
    case Cancelled;
}
