<?php

declare(strict_types=1);

namespace App\Billing\Extension;

use App\Admin\Extension\RecordPanel;
use App\Billing\ReadModel\InvoiceListQuery;

/**
 * The invoices on a deal's page: Crm never sees Billing, the panel finds its place. Costs the page one statement, for
 * admins only.
 */
final readonly class DealInvoicesPanel implements RecordPanel
{
    public function __construct(
        private InvoiceListQuery $invoices,
    ) {
    }

    public function recordType(): string
    {
        return 'deal';
    }

    public function template(): string
    {
        return 'admin/billing/_deal_panel.html.twig';
    }

    public function context(string $recordId): array
    {
        return ['deal_invoices' => $this->invoices->ofDeal($recordId)];
    }

    public function priority(): int
    {
        return 100;
    }

    public function requiredRole(): string
    {
        return 'ROLE_ADMIN';
    }
}
