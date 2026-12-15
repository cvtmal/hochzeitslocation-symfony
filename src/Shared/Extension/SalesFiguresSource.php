<?php

declare(strict_types=1);

namespace App\Shared\Extension;

use App\Shared\ValueObject\SalesFigures;

/**
 * The deal figures for the sales board in Stats. Crm implements it; Shared holds the contract because
 * neither module may depend on the other.
 */
interface SalesFiguresSource
{
    /**
     * Year and month are the calendar ones of `$today`, in its own timezone.
     */
    public function figures(\DateTimeImmutable $today): SalesFigures;
}
