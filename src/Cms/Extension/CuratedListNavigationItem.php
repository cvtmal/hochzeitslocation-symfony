<?php

declare(strict_types=1);

namespace App\Cms\Extension;

use App\Admin\Extension\NavigationItem;
use App\Admin\Extension\NavigationSection;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * "Die schönsten" in the CMS section (#81). It stays active on `admin_curated_list_edit`
 * (the registry's prefix rule).
 */
final class CuratedListNavigationItem implements NavigationItem
{
    public function section(): NavigationSection
    {
        return NavigationSection::Cms;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('curated.nav', [], 'cms');
    }

    public function icon(): string
    {
        return 'file-text';
    }

    public function route(): string
    {
        return 'admin_curated_list';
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
     * After Regionen (150), before Textbausteine (100).
     */
    public function priority(): int
    {
        return 125;
    }

    public function requiredRole(): string
    {
        return 'ROLE_EDITOR';
    }
}
