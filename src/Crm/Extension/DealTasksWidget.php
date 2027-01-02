<?php

declare(strict_types=1);

namespace App\Crm\Extension;

use App\Admin\Extension\DashboardWidget;
use App\Admin\Extension\WidgetSize;
use App\Admin\Security\AdminIdentity;
use App\Crm\ReadModel\DealTaskPreview;
use App\Crm\ReadModel\SalesDayQuery;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * "Heute an deinen Deals" (S42): the viewer's open tasks on deals, and everybody's, that are due today or overdue.
 */
final readonly class DealTasksWidget implements DashboardWidget
{
    public const int LIMIT = 5;

    public function __construct(
        private SalesDayQuery $day,
        private Security $security,
    ) {
    }

    public function title(): TranslatableInterface
    {
        return new TranslatableMessage('deal.widget.tasks.title', [], 'crm');
    }

    public function template(): string
    {
        return 'admin/crm/widgets/_deal_tasks.html.twig';
    }

    public function context(): array
    {
        $user = $this->security->getUser();

        return [
            'preview' => $user instanceof AdminIdentity ? $this->day->dueTasks($user->id(), self::LIMIT) : new DealTaskPreview([], 0),
        ];
    }

    public function size(): WidgetSize
    {
        return WidgetSize::Medium;
    }

    /**
     * The sales person's day (490, 480, 470) stands between Neue Anfragen (500) and Zugriffsanfragen (450).
     */
    public function priority(): int
    {
        return 490;
    }

    public function requiredRole(): string
    {
        return 'ROLE_EDITOR';
    }
}
