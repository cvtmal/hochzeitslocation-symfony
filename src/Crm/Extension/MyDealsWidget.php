<?php

declare(strict_types=1);

namespace App\Crm\Extension;

use App\Admin\Extension\DashboardWidget;
use App\Admin\Extension\WidgetSize;
use App\Admin\Security\AdminIdentity;
use App\Crm\ReadModel\MyDeals;
use App\Crm\ReadModel\SalesDayQuery;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * "Meine Deals" (S42): the viewer's open deals, and those without a «Zuständig», longest in their phase. The number won this month stands in the card's
 * head, because a card of its own would need a statement of its own.
 */
final readonly class MyDealsWidget implements DashboardWidget
{
    public const int LIMIT = 5;

    public function __construct(
        private SalesDayQuery $day,
        private Security $security,
    ) {
    }

    public function title(): TranslatableInterface
    {
        return new TranslatableMessage('deal.widget.mine.title', [], 'crm');
    }

    public function template(): string
    {
        return 'admin/crm/widgets/_open_deals.html.twig';
    }

    public function context(): array
    {
        $user = $this->security->getUser();
        $deals = $user instanceof AdminIdentity ? $this->day->ownDeals($user->id(), self::LIMIT) : new MyDeals([], 0);

        return [
            'rows' => $deals->longest,
            'head' => new TranslatableMessage('deal.widget.mine.won', ['count' => $deals->wonThisMonth], 'crm'),
            'intro' => new TranslatableMessage('deal.widget.mine.longest', [], 'crm'),
            'empty' => new TranslatableMessage('deal.widget.mine.empty', [], 'crm'),
        ];
    }

    public function size(): WidgetSize
    {
        return WidgetSize::Medium;
    }

    public function priority(): int
    {
        return 470;
    }

    public function requiredRole(): string
    {
        return 'ROLE_EDITOR';
    }
}
