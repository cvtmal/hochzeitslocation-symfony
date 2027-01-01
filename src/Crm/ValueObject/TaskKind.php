<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * What an automatic task of a deal is for (S39): the PHP side of `chk_crm_tasks_kind`, in its order. Every other task
 * has none (NULL).
 */
enum TaskKind: string
{
    case Invoice = 'invoice';
    case RenewalInvoice = 'renewal_invoice';
    case Downgrade = 'downgrade';
}
