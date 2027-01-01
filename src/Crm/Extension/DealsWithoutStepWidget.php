<?php

declare(strict_types=1);

namespace App\Crm\Extension;

use App\Admin\Extension\DashboardWidget;
use App\Admin\Extension\WidgetSize;
use App\Admin\Security\AdminIdentity;
use App\Crm\ReadModel\OpenDealPreview;
use App\Crm\ReadModel\SalesDayQuery;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * "Deals ohne nächsten Schritt" (S42): the viewer's open deals without an open task.
 */
final readonly class DealsWithoutStepWidget implements DashboardWidget
{
    public const int LIMIT = 5;

    public function __construct(
        private SalesDayQuery $day,
        private Security $security,
    ) {
    }

    public function title(): TranslatableInterface
    {
        return new TranslatableMessage('deal.widget.without_step.title', [], 'crm');
    }

    public function template(): string
    {
        return 'admin/crm/widgets/_open_deals.html.twig';
    }

    public function context(): array
    {
        $user = $this->security->getUser();
        $preview = $user instanceof AdminIdentity ? $this->day->withoutOpenTask($user->id(), self::LIMIT) : new OpenDealPreview([], 0);
        $shown = \count($preview->rows);

        return [
            'rows' => $preview->rows,
            'head' => $preview->total > $shown ? new TranslatableMessage('deal.widget.shown', ['shown' => $shown, 'total' => $preview->total], 'crm') : null,
            'intro' => null,
            'empty' => new TranslatableMessage('deal.widget.without_step.empty', [], 'crm'),
        ];
    }

    public function size(): WidgetSize
    {
        return WidgetSize::Medium;
    }

    public function priority(): int
    {
        return 480;
    }

    public function requiredRole(): string
    {
        return 'ROLE_EDITOR';
    }
}
