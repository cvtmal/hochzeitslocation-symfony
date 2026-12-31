<?php

declare(strict_types=1);

namespace App\Cms\Extension;

use App\Admin\Extension\NavigationItem;
use App\Admin\Extension\NavigationSection;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * "Location-Empfehlungen" in the CMS section (#22). It stays active on `admin_expert_reports_new`, `_edit` and
 * `_delete` (the registry's prefix rule).
 */
final class ExpertReportsNavigationItem implements NavigationItem
{
    public function section(): NavigationSection
    {
        return NavigationSection::Cms;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('expert_reports.nav', [], 'cms');
    }

    public function icon(): string
    {
        return 'file-text';
    }

    public function route(): string
    {
        return 'admin_expert_reports';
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
     * Below Ratgeber (175), above Regionen (150).
     */
    public function priority(): int
    {
        return 170;
    }

    public function requiredRole(): string
    {
        return 'ROLE_EDITOR';
    }
}
