<?php

declare(strict_types=1);

namespace App\Crm\Extension;

use App\Admin\Extension\NavigationItem;
use App\Admin\Extension\NavigationSection;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * «Finanzen» (S35), below Rechnungen (250), above Anfragen (200). Admin only, as every page with sums of money (S33).
 */
final readonly class FinanceNavigationItem implements NavigationItem
{
    public function section(): NavigationSection
    {
        return NavigationSection::Crm;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('nav.finance', [], 'crm');
    }

    public function icon(): string
    {
        return 'chart-column';
    }

    public function route(): string
    {
        return 'admin_crm_finance';
    }

    public function routeParameters(): array
    {
        return [];
    }

    public function badge(): ?int
    {
        return null;
    }

    public function priority(): int
    {
        return 240;
    }

    public function requiredRole(): string
    {
        return 'ROLE_ADMIN';
    }
}
