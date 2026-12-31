<?php

declare(strict_types=1);

namespace App\Contributions\Extension;

use App\Admin\Extension\NavigationItem;
use App\Admin\Extension\NavigationSection;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * "Themen" in the CMS section (R-103).
 */
final class TopicsNavigationItem implements NavigationItem
{
    public function section(): NavigationSection
    {
        return NavigationSection::Cms;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('topic.nav', [], 'contributions');
    }

    public function icon(): string
    {
        return 'square-check-big';
    }

    public function route(): string
    {
        return 'admin_topics';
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
     * Below Hochzeitstipps (175), above Location-Empfehlungen (170).
     */
    public function priority(): int
    {
        return 173;
    }

    public function requiredRole(): string
    {
        return 'ROLE_EDITOR';
    }
}
