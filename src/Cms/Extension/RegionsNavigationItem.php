<?php

declare(strict_types=1);

namespace App\Cms\Extension;

use App\Admin\Extension\NavigationItem;
use App\Admin\Extension\NavigationSection;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * "Regionen" in the CMS section (#76). It stays active on `admin_regions_edit` and
 * `_new` (the registry's prefix rule).
 */
final class RegionsNavigationItem implements NavigationItem
{
    public function section(): NavigationSection
    {
        return NavigationSection::Cms;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('region.nav', [], 'cms');
    }

    public function icon(): string
    {
        return 'search';
    }

    public function route(): string
    {
        return 'admin_regions';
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
     * After Landingpages (200), before Textbausteine (100).
     */
    public function priority(): int
    {
        return 150;
    }

    public function requiredRole(): string
    {
        return 'ROLE_EDITOR';
    }
}
