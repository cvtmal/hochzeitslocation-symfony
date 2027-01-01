<?php

declare(strict_types=1);

namespace App\Billing\Extension;

use App\Billing\ValueObject\InvoicePrefill;

/**
 * Where a new invoice gets its customer from. The CRM implements it, because Billing may not use the CRM: this way no
 * class or route of the CRM is named here.
 */
interface CustomerDirectory
{
    /**
     * Null for an id that is unknown or no id at all.
     */
    public function forCompany(string $companyId): ?InvoicePrefill;

    /**
     * Null for an id that is unknown or no id at all.
     */
    public function forDeal(string $dealId): ?InvoicePrefill;

    /**
     * The address that answers the company picker ({@see \App\Admin\Form\ComboboxType}, option `url`).
     */
    public function lookupUrl(): string;
}
