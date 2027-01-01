<?php

declare(strict_types=1);

namespace App\Billing\Extension;

use App\Admin\Extension\NavigationItem;
use App\Admin\Extension\NavigationSection;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * "Bexio" in the settings, below E-Mail-Vorlagen (100).
 */
final readonly class BillingSettingsNavigationItem implements NavigationItem
{
    public function section(): NavigationSection
    {
        return NavigationSection::Settings;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('nav.settings', [], 'billing');
    }

    public function icon(): string
    {
        return 'landmark';
    }

    public function route(): string
    {
        return 'admin_billing_settings';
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
        return 50;
    }

    public function requiredRole(): string
    {
        return 'ROLE_ADMIN';
    }
}
