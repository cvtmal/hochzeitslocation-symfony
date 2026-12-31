<?php

declare(strict_types=1);

namespace App\Contributions\Extension;

use App\Admin\Extension\NavigationItem;
use App\Admin\Extension\NavigationSection;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * "Einladungen" in the CMS section (R-99).
 */
final class InvitationsNavigationItem implements NavigationItem
{
    public function section(): NavigationSection
    {
        return NavigationSection::Cms;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('nav', [], 'contributions');
    }

    public function icon(): string
    {
        return 'mail';
    }

    public function route(): string
    {
        return 'admin_invitations';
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
     * Below Location-Empfehlungen (170), above Regionen (150).
     */
    public function priority(): int
    {
        return 165;
    }

    public function requiredRole(): string
    {
        return 'ROLE_EDITOR';
    }
}
