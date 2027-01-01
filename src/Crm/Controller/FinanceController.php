<?php

declare(strict_types=1);

namespace App\Crm\Controller;

use App\Billing\ReadModel\InvoiceFiguresQuery;
use App\Billing\ReadModel\InvoiceMonth;
use App\Crm\ReadModel\DealFigures;
use App\Crm\ReadModel\DealFiguresQuery;
use App\Shared\Translation\LocalizedRoutes;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * «Finanzen» (S35): what was invoiced, paid, is open and overdue, and the deals by package. Our own tables only, never a
 * call to the billing system. `requiredRole()` of the sidebar item only hides the link; this class is the gate.
 */
#[IsGranted('ROLE_ADMIN')]
final class FinanceController extends AbstractController
{
    private const string ZONE = 'Europe/Zurich';

    public function __construct(
        private readonly InvoiceFiguresQuery $invoices,
        private readonly DealFiguresQuery $deals,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/admin/finanzen', name: 'admin_crm_finance', options: [LocalizedRoutes::UNLOCALIZED => true], methods: ['GET'])]
    public function __invoke(): Response
    {
        $today = $this->clock->now()->setTimezone(new \DateTimeZone(self::ZONE))->setTime(0, 0);
        $months = $this->invoices->months($today);
        $deals = $this->deals->byPackage($today);

        return $this->render('admin/crm/finance/index.html.twig', [
            'outstanding' => $this->invoices->outstanding($today),
            'month' => $months[array_key_last($months)],
            'year' => self::year($months, $today),
            'months' => $months,
            'deals' => $deals,
            'deals_total' => self::total($deals),
        ]);
    }

    /**
     * Added up from the rows of the table, so that the two can never disagree.
     *
     * @param list<InvoiceMonth> $months
     *
     * @return array<string, int>
     */
    private static function year(array $months, \DateTimeImmutable $today): array
    {
        $ofYear = array_filter(
            $months,
            static fn (InvoiceMonth $row): bool => $row->month->format('Y') === $today->format('Y'),
        );

        return [
            'invoicedRappen' => array_sum(array_map(static fn (InvoiceMonth $row): int => $row->invoicedRappen, $ofYear)),
            'paidRappen' => array_sum(array_map(static fn (InvoiceMonth $row): int => $row->paidRappen, $ofYear)),
            'openRappen' => array_sum(array_map(static fn (InvoiceMonth $row): int => $row->openRappen, $ofYear)),
            'overdueRappen' => array_sum(array_map(static fn (InvoiceMonth $row): int => $row->overdueRappen, $ofYear)),
        ];
    }

    /**
     * @param list<DealFigures> $deals
     *
     * @return array<string, int>
     */
    private static function total(array $deals): array
    {
        return [
            'wonMonthRappen' => array_sum(array_map(static fn (DealFigures $row): int => $row->wonMonthRappen, $deals)),
            'wonMonthCount' => array_sum(array_map(static fn (DealFigures $row): int => $row->wonMonthCount, $deals)),
            'wonYearRappen' => array_sum(array_map(static fn (DealFigures $row): int => $row->wonYearRappen, $deals)),
            'wonYearCount' => array_sum(array_map(static fn (DealFigures $row): int => $row->wonYearCount, $deals)),
            'openRappen' => array_sum(array_map(static fn (DealFigures $row): int => $row->openRappen, $deals)),
            'openCount' => array_sum(array_map(static fn (DealFigures $row): int => $row->openCount, $deals)),
        ];
    }
}
