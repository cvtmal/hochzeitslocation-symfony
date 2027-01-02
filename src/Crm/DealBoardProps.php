<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\ReadModel\DealBoard;
use App\Crm\ReadModel\DealBoardCard;
use App\Crm\ReadModel\DealColumn;
use App\Crm\ReadModel\DealFilter;
use App\Crm\ValueObject\DealProperty;
use App\Crm\ValueObject\LostReason;
use App\Shared\Twig\SwissFormatExtension;
use App\Shared\ValueObject\Chf;
use App\Venues\ValueObject\Package;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The props of the `deal-board` island (D12, D16), everything it shows, so the board costs no request after the page.
 * Strings with a value in them carry `%name` markers, which the island fills in. Without `$withSums` no sum over several
 * deals is in them, because props are page source (S33).
 */
final readonly class DealBoardProps
{
    /** Island prop => key in `crm`, with the markers it is translated with. */
    private const array LABELS = [
        'sum' => ['deal.board.column_sum', ['sum' => '%sum']],
        'more' => ['deal.board.more', ['n' => '%n']],
        'next' => ['deal.board.next', []],
        'nextTo' => ['deal.board.next_to', ['deal' => '%deal', 'stage' => '%stage']],
        'moveOf' => ['deal.board.move_of', ['deal' => '%deal']],
        'moved' => ['deal.board.moved', ['deal' => '%deal', 'stage' => '%stage']],
        'movedBack' => ['deal.board.moved_back', ['deal' => '%deal', 'stage' => '%stage']],
        'closesOn' => ['deal.board.closes_on', ['date' => '%date']],
        'closeOverdue' => ['deal.board.close_overdue', []],
        'noTask' => ['deal.board.no_task', []],
        'taskDue' => ['deal.board.task_due', ['date' => '%date']],
        'taskOverdue' => ['deal.board.task_overdue', ['date' => '%date']],
        'sinceToday' => ['deal.board.in_stage', ['days' => 0]],
        'wonOn' => ['deal.board.won_on', ['date' => '%date']],
        'lostBecause' => ['deal.board.lost_because', ['reason' => '%reason']],
        'owner' => ['deal.board.owner', ['name' => '%name']],
        'noOwner' => ['list.filter.owner_none', []],
        'lostTitle' => ['deal.record.lost.title', []],
        'lostText' => ['deal.board.lost.text', ['deal' => '%deal']],
        'lostReason' => ['deal.record.lost.reason', []],
        'lostChoose' => ['deal.board.lost.choose', []],
        'lostRequired' => ['deal.board.lost.required', []],
        'lostConfirm' => ['deal.record.lost.confirm', []],
        'lostCancel' => ['deal.record.lost.cancel', []],
        'lostClose' => ['deal.record.lost.close', []],
        'winTitle' => ['deal.win.title', []],
        'winText' => ['deal.win.text', []],
        'winPackage' => ['deal.property.package', []],
        'winChoose' => ['deal.win.package_choose', []],
        'winAmount' => ['deal.start.amount', []],
        'winConfirm' => ['deal.win.confirm', []],
        'winCancel' => ['deal.win.cancel', []],
        'winClose' => ['deal.win.close', []],
        'stale' => ['deal.board.stale', []],
        'notFound' => ['deal.board.not_found', []],
        'reload' => ['deal.board.reload', []],
        'sessionGone' => ['deal.board.session_gone', []],
        'forbidden' => ['deal.board.forbidden', []],
        'error' => ['deal.board.error', []],
    ];

    public function __construct(
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
        private SwissFormatExtension $swiss,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function of(DealBoard $board, DealFilter $filter, bool $withSums): array
    {
        return [
            'columns' => array_map(fn (DealColumn $column): array => $this->column($column, $filter, $withSums), $board->columns),
            'lostReasons' => array_map(fn (LostReason $reason): array => ['value' => $reason->value, 'label' => $reason->trans($this->translator)], LostReason::cases()),
            'packages' => array_map(fn (Package $package): array => ['value' => $package->value, 'label' => $package->trans($this->translator)], DealProperty::packages()),
            'labels' => $this->labels($withSums),
        ];
    }

    /**
     * The figure of the head (`Pipeline.dc.html`), the page's text and the island's after a move. Without a sum, or while no open deal has a price, it is the count alone.
     */
    public function openFigure(?int $sumRappen, int $count): string
    {
        if (null === $sumRappen || (0 === $sumRappen && $count > 0)) {
            return $this->translator->trans('deal.board.open_count', ['count' => $count, 'n' => $this->swiss->number($count)], 'crm');
        }

        return $this->translator->trans('deal.board.open', [
            'sum' => Chf::format($sumRappen),
            'count' => $count,
            'n' => $this->swiss->number($count),
        ], 'crm');
    }

    /**
     * @return array<string, mixed>
     */
    private function column(DealColumn $column, DealFilter $filter, bool $withSums): array
    {
        $code = $column->stage->code;

        return [
            'code' => $code,
            'label' => $this->translator->trans('deal.stage.'.$code, [], 'crm'),
            'isWon' => $column->stage->isWon,
            'isLost' => $column->stage->isLost,
            'count' => $column->count,
            'sumRappen' => $withSums ? $column->sumRappen : null,
            'moreHref' => $this->urls->generate('admin_crm_deals', array_filter(
                ['ansicht' => 'liste', 'stage' => $code, 'owner' => $filter->owner, 'abschluss' => $filter->month],
                static fn (?string $value): bool => null !== $value,
            )),
            'cards' => array_map($this->card(...), $column->cards),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function card(DealBoardCard $card): array
    {
        return [
            'id' => $card->id,
            'company' => $card->companyName,
            'href' => $this->urls->generate('admin_crm_deals_show', ['id' => $card->id]),
            'stageUrl' => $this->urls->generate('admin_api_crm_deal_stage', ['id' => $card->id]),
            'winUrl' => $this->urls->generate('admin_api_crm_deal_win', ['id' => $card->id]),
            'package' => null === $card->package ? null : ['code' => $card->package->value, 'label' => $card->package->trans($this->translator)],
            'amountRappen' => $card->amountRappen,
            'expectedCloseOn' => $card->expectedCloseOn,
            'closeOverdue' => $card->closeOverdue,
            'closedOn' => $card->closedOn,
            'lostReason' => $card->lostReason?->value,
            'ownerName' => $card->ownerName,
            'ownerInitials' => $card->ownerInitials(),
            'task' => null === $card->taskTitle ? null : ['title' => $card->taskTitle, 'dueOn' => $card->taskDueOn, 'overdue' => $card->taskOverdue],
            'since' => $this->translator->trans('deal.board.in_stage', ['days' => $card->daysInStage], 'crm'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function labels(bool $withSums): array
    {
        $labels = [
            'openOne' => $this->openLabel(1, $withSums),
            'openOther' => $this->openLabel(2, $withSums),
            'openCountOne' => $this->openLabel(1, false),
            'openCountOther' => $this->openLabel(2, false),
            'winRequired' => $this->translator->trans('ui.form.required_hint', [], 'admin'),
        ];
        foreach (self::LABELS as $prop => [$key, $markers]) {
            $labels[$prop] = $this->translator->trans($key, $markers, 'crm');
        }

        return $labels;
    }

    private function openLabel(int $count, bool $withSums): string
    {
        return $this->translator->trans($withSums ? 'deal.board.open' : 'deal.board.open_count', ['sum' => '%sum', 'count' => $count, 'n' => '%n'], 'crm');
    }
}
