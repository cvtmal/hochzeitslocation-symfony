<?php

declare(strict_types=1);

namespace App\Portal\Extension;

use App\Admin\Extension\NavigationItem;
use App\Admin\Extension\NavigationSection;
use App\Portal\ReadModel\PortalAccessRequestBadge;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * "Partner" in the CMS section (#84), with the submissions that wait for a decision as its badge.
 */
final readonly class PartnerSubmissionsNavigationItem implements NavigationItem
{
    public function __construct(private PortalAccessRequestBadge $badge)
    {
    }

    public function section(): NavigationSection
    {
        return NavigationSection::Cms;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('admin.partners.nav', [], 'portal');
    }

    public function icon(): string
    {
        return 'external-link';
    }

    public function route(): string
    {
        return 'admin_portal_partners';
    }

    public function routeParameters(): array
    {
        return [];
    }

    public function badge(): ?int
    {
        $count = $this->badge->partners();

        return 0 === $count ? null : $count;
    }

    /**
     * Below Prüfung (250), above Textbausteine (100).
     */
    public function priority(): int
    {
        return 200;
    }

    public function requiredRole(): string
    {
        return 'ROLE_EDITOR';
    }
}
