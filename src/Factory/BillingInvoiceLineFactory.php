<?php

declare(strict_types=1);

namespace App\Factory;

use App\Billing\Entity\BillingInvoiceLine;
use App\Billing\ValueObject\InvoiceLineInput;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * The totals of the invoice do not follow: use {@see BillingInvoiceFactory::withLines()}, unless a test wants them apart.
 *
 * @extends PersistentObjectFactory<BillingInvoiceLine>
 */
final class BillingInvoiceLineFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return BillingInvoiceLine::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'invoice' => BillingInvoiceFactory::new(),
            'position' => 1,
            'line' => new InvoiceLineInput('Paket Premium', 1, 65000),
        ];
    }
}
