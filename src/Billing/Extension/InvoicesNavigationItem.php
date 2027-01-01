<?php

declare(strict_types=1);

namespace App\Billing\Extension;

use App\Admin\Extension\NavigationItem;
use App\Admin\Extension\NavigationSection;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * "Rechnungen" in the CRM section. It stays active on every route named `admin_billing_invoices_…`.
 */
final readonly class InvoicesNavigationItem implements NavigationItem
{
    public function section(): NavigationSection
    {
        return NavigationSection::Crm;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('nav.invoices', [], 'billing');
    }

    public function icon(): string
    {
        return 'file-text';
    }

    public function route(): string
    {
        return 'admin_billing_invoices';
    }

    public function routeParameters(): array
    {
        return [];
    }

    public function badge(): ?int
    {
        return null;
    }

    /**
     * Below Deals (300), above Anfragen (200).
     */
    public function priority(): int
    {
        return 250;
    }

    public function requiredRole(): string
    {
        return 'ROLE_ADMIN';
    }
}
