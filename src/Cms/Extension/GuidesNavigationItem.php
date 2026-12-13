<?php

declare(strict_types=1);

namespace App\Cms\Extension;

use App\Admin\Extension\NavigationItem;
use App\Admin\Extension\NavigationSection;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * "Ratgeber" in the CMS section (#80). It stays active on `admin_guides_new`, `_edit` and `_delete` (the
 * registry's prefix rule); the author screens (`admin_authors…`) mark nothing.
 */
final class GuidesNavigationItem implements NavigationItem
{
    public function section(): NavigationSection
    {
        return NavigationSection::Cms;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('guides.nav', [], 'cms');
    }

    public function icon(): string
    {
        return 'file-text';
    }

    public function route(): string
    {
        return 'admin_guides';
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
     * Below Prüfung (250) and Partner (200), above Textbausteine (100).
     */
    public function priority(): int
    {
        return 175;
    }

    public function requiredRole(): string
    {
        return 'ROLE_EDITOR';
    }
}
