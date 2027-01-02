<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

use App\Admin\ValueObject\AdminRole;
use App\Billing\Adapter\InMemory\InMemoryBillingSystem;
use App\Billing\Entity\BillingInvoice;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Billing\ValueObject\InvoiceStatus;
use App\Crm\Entity\Deal;
use App\Factory\BillingInvoiceFactory;
use App\Factory\DealFactory;
use App\Factory\VenueFactory;
use App\Shared\ValueObject\Chf;
use App\Story\AdminStory;
use App\Story\BillingStory;
use App\Story\CrmStory;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Billing\ScriptedBillingSystem;
use App\Venues\ValueObject\Package;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Story;
use Zenstruck\Foundry\Test\Factories;

/**
 * «Finanzen» (#114) against the demo data. The seed's dates follow the real today, so the expected figures are no
 * literals: the test adds up the entities in PHP, on purpose without the read models and without SQL.
 */
final class FinancePageTest extends WebTestCase
{
    use AdminSession;
    use ClockSensitiveTrait;
    use Factories;

    private const string PAGE = '/admin/finanzen';
    private const string OPEN_INVOICES = '/admin/rechnungen?status=open';

    private const array MONTHS = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    public function test_an_editor_is_refused_and_has_no_sidebar_item(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertNotContains('Finanzen', self::texts($crawler->filter('.sidebar__label')));
        self::assertCount(0, $crawler->filter('a[href="'.self::PAGE.'"]'));

        $this->client->request('GET', self::PAGE);

        self::assertResponseStatusCodeSame(403);
    }

    public function test_every_figure_equals_a_hand_count_of_the_seed(): void
    {
        $billing = new ScriptedBillingSystem(new InMemoryBillingSystem());
        self::getContainer()->set(InMemoryBillingSystem::class, $billing);
        $this->seed();
        $invoices = $this->entityManager()->getRepository(BillingInvoice::class)->findAll();
        $deals = $this->entityManager()->getRepository(Deal::class)->findAll();
        self::assertCount(12, $invoices, 'BillingStory skips when the CRM lacks the deals or Locations it needs.');
        // The page and the hand count share one day, also over midnight.
        $now = new \DateTimeImmutable();
        self::mockTime($now);
        $today = $now->setTimezone(self::zurich())->setTime(0, 0);

        $tiles = self::countOutstanding($invoices, $today);
        $months = self::countMonths($invoices, $today);
        $month = $months[$today->format('Y-m')];
        $year = [0, 0, 0, 0];
        foreach ($months as $key => $figures) {
            if (str_starts_with($key, $today->format('Y'))) {
                foreach ($figures as $column => $rappen) {
                    $year[$column] += $rappen;
                }
            }
        }
        $ofPackage = static fn (?Package $package): array => self::countDeals(
            array_filter($deals, static fn (Deal $deal): bool => $deal->package() === $package),
            $today,
        );
        $total = self::countDeals($deals, $today);

        // Zeros on both sides would prove nothing.
        self::assertGreaterThan(0, $month[0], 'The seed has an invoice of today.');
        self::assertGreaterThan(0, $month[1], 'The seed has a payment of today.');
        self::assertGreaterThan(0, $tiles[2], 'The seed has an overdue invoice.');
        self::assertGreaterThan($tiles[2], $tiles[0], 'The seed has an open invoice that is not overdue.');
        self::assertGreaterThan(0, $total[4], 'The seed has open deals.');

        $this->logInAs();
        $crawler = $this->client->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();
        self::assertSame([
            ['Offen (inkl. MWST)', Chf::display($tiles[0]), self::invoices($tiles[1]), self::OPEN_INVOICES],
            ['Überfällig (inkl. MWST)', Chf::display($tiles[2]), self::invoices($tiles[3]), self::OPEN_INVOICES],
        ], self::tiles($crawler));
        self::assertSame([
            self::invoiceRow('Dieser Monat', $month),
            self::invoiceRow('Dieses Jahr', $year),
        ], self::rows($crawler, '#finance-invoices-table'));

        $monthRows = [];
        $chartRows = [];
        foreach ($months as $key => $figures) {
            $monthRows[] = self::invoiceRow(self::monthName($key), $figures);
            $chartRows[] = [self::monthName($key), Chf::format((int) round($figures[0] / 100) * 100)];
        }
        self::assertCount(12, $monthRows);
        self::assertSame($monthRows, self::rows($crawler, '#finance-months-table'));
        self::assertSame($chartRows, self::rows($crawler, '.bar-chart table'));

        self::assertSame([
            self::dealRow('Premium', $ofPackage(Package::Premium)),
            self::dealRow('Standard', $ofPackage(Package::Standard)),
            self::dealRow('Kein Paket', $ofPackage(null)),
            self::dealRow('Total', $total),
        ], self::dealRows($crawler));

        self::assertSame(0, $billing->totalCalls(), 'The page reads our own tables only.');
    }

    /**
     * The seed cannot show this in January, when month and year are the same.
     */
    public function test_this_year_starts_in_january_and_the_last_row_adds_up_the_packages(): void
    {
        // Half past midnight on 1 June in Zurich, still May in UTC.
        self::mockTime('2026-05-31T22:30:00+00:00');
        $this->invoice(100000, '2025-12-20', '2026-01-19', paidOn: '2026-01-05');
        $this->invoice(20000, '2026-02-10', '2026-03-12');
        $this->invoice(10000, '2026-06-01', '2026-06-01');
        DealFactory::new(['package' => Package::Premium, 'amountRappen' => 65000])->inStage('won', new \DateTimeImmutable('2026-05-31T22:10:00+00:00'))->create();
        DealFactory::new(['package' => Package::Standard, 'amountRappen' => 25000])->inStage('won', new \DateTimeImmutable('2026-02-03T10:00:00+00:00'))->create();
        DealFactory::new(['package' => null, 'amountRappen' => 30000])->inStage('won', new \DateTimeImmutable('2025-11-03T10:00:00+00:00'))->create();

        $this->logInAs();
        $crawler = $this->client->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();
        self::assertSame([
            ['Dieser Monat', 'CHF 108.10', 'CHF 0', 'CHF 108.10', 'CHF 0'],
            ['Dieses Jahr', 'CHF 324.30', "CHF 1'081", 'CHF 324.30', 'CHF 216.20'],
        ], self::rows($crawler, '#finance-invoices-table'));
        $months = self::rows($crawler, '#finance-months-table');
        self::assertSame(['Juli 2025', 'Juni 2026'], [$months[0][0], $months[11][0]]);
        self::assertSame([
            ['Premium', ['CHF 650', '1 Deal'], ['CHF 650', '1 Deal'], ['CHF 0', '0 Deals']],
            ['Standard', ['CHF 0', '0 Deals'], ['CHF 250', '1 Deal'], ['CHF 0', '0 Deals']],
            ['Kein Paket', ['CHF 0', '0 Deals'], ['CHF 0', '0 Deals'], ['CHF 0', '0 Deals']],
            ['Total', ['CHF 650', '1 Deal'], ['CHF 900', '2 Deals'], ['CHF 0', '0 Deals']],
        ], self::dealRows($crawler));
    }

    public function test_open_deals_without_a_price_have_no_sum(): void
    {
        DealFactory::createOne();
        $this->logInAs();

        $none = ['CHF 0', '0 Deals'];
        self::assertSame([
            ['Premium', $none, $none, $none],
            ['Standard', $none, $none, $none],
            ['Kein Paket', $none, $none, ['—', '1 Deal']],
            ['Total', $none, $none, ['—', '1 Deal']],
        ], self::dealRows($this->client->request('GET', self::PAGE)));

        DealFactory::createOne(['package' => Package::Premium, 'amountRappen' => 120000]);

        $rows = self::dealRows($this->client->request('GET', self::PAGE));
        self::assertSame([['—', '1 Deal'], ["CHF 1'200", '2 Deals']], [$rows[2][3], $rows[3][3]]);
    }

    public function test_the_page_shows_zeros_without_invoices_and_deals(): void
    {
        $this->logInAs();

        $crawler = $this->client->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();
        self::assertSame([
            ['Offen (inkl. MWST)', 'CHF 0', '0 Rechnungen', self::OPEN_INVOICES],
            ['Überfällig (inkl. MWST)', 'CHF 0', '0 Rechnungen', self::OPEN_INVOICES],
        ], self::tiles($crawler));
        self::assertSame([
            ['Dieser Monat', 'CHF 0', 'CHF 0', 'CHF 0', 'CHF 0'],
            ['Dieses Jahr', 'CHF 0', 'CHF 0', 'CHF 0', 'CHF 0'],
        ], self::rows($crawler, '#finance-invoices-table'));

        $months = self::rows($crawler, '#finance-months-table');
        self::assertCount(12, $months);
        foreach ($months as $row) {
            self::assertSame(['CHF 0', 'CHF 0', 'CHF 0', 'CHF 0'], \array_slice($row, 1), $row[0]);
        }
        self::assertCount(12, self::rows($crawler, '.bar-chart table'));

        $none = ['CHF 0', '0 Deals'];
        self::assertSame([
            ['Premium', $none, $none, $none],
            ['Standard', $none, $none, $none],
            ['Kein Paket', $none, $none, $none],
            ['Total', $none, $none, $none],
        ], self::dealRows($crawler));
    }

    /**
     * Eight venues, as many as CrmStory links: with fewer there are too few Locations for BillingStory, which then
     * writes nothing. They need an inquiry address, because CrmStory writes inquiries to them.
     */
    private function seed(): void
    {
        VenueFactory::new()->withoutLocation()->withContact()->many(8)->create();
        foreach ([AdminStory::class, CrmStory::class, BillingStory::class] as $class) {
            // From the container, so the constructor arguments are autowired.
            $story = self::getContainer()->get($class);
            self::assertInstanceOf(Story::class, $story);
            $story->build();
        }

        // What is counted is what the database holds.
        $this->entityManager()->clear();
    }

    /**
     * @param int $net without VAT, which adds 8.1 %
     */
    private function invoice(int $net, string $issuedOn, string $dueOn, ?string $paidOn = null): void
    {
        $invoice = BillingInvoiceFactory::new(['issuedOn' => new \DateTimeImmutable($issuedOn), 'dueOn' => new \DateTimeImmutable($dueOn)])
            ->withLines([new InvoiceLineInput('Paket', 1, $net)])
            ->issued('system-'.$issuedOn, 'RE-'.$issuedOn);

        (null === $paidOn ? $invoice : $invoice->paid(new \DateTimeImmutable($paidOn)))->create();
    }

    /**
     * @param list<BillingInvoice> $invoices
     *
     * @return array{int, int, int, int} open Rappen, open invoices, overdue Rappen, overdue invoices
     */
    private static function countOutstanding(array $invoices, \DateTimeImmutable $today): array
    {
        $sums = [0, 0, 0, 0];
        foreach ($invoices as $invoice) {
            if (!self::isOwed($invoice)) {
                continue;
            }
            $sums[0] += $invoice->openRappen();
            ++$sums[1];
            if (self::isPastDue($invoice, $today)) {
                $sums[2] += $invoice->openRappen();
                ++$sums[3];
            }
        }

        return $sums;
    }

    /**
     * @param list<BillingInvoice> $invoices
     *
     * @return array<string, array{int, int, int, int}> by `2026-12`, oldest first: invoiced, paid, open, overdue
     */
    private static function countMonths(array $invoices, \DateTimeImmutable $today): array
    {
        $months = [];
        for ($back = 11; $back >= 0; --$back) {
            $months[$today->modify('first day of this month')->modify(\sprintf('-%d months', $back))->format('Y-m')] = [0, 0, 0, 0];
        }

        foreach ($invoices as $invoice) {
            if (!self::isOwed($invoice) && InvoiceStatus::Paid !== $invoice->state()) {
                continue;
            }

            $issued = $invoice->issuedOn()->format('Y-m');
            if (isset($months[$issued])) {
                $months[$issued][0] += $invoice->totals()->totalRappen;
                $months[$issued][2] += self::isOwed($invoice) ? $invoice->openRappen() : 0;
                $months[$issued][3] += self::isOwed($invoice) && self::isPastDue($invoice, $today) ? $invoice->openRappen() : 0;
            }

            $paid = ($invoice->lastPaidOn() ?? $invoice->issuedOn())->format('Y-m');
            if (isset($months[$paid])) {
                $months[$paid][1] += $invoice->paidRappen();
            }
        }

        return $months;
    }

    private static function isOwed(BillingInvoice $invoice): bool
    {
        return \in_array($invoice->state(), [InvoiceStatus::Open, InvoiceStatus::PartlyPaid], true);
    }

    private static function isPastDue(BillingInvoice $invoice, \DateTimeImmutable $today): bool
    {
        return $invoice->dueOn()->format('Y-m-d') < $today->format('Y-m-d');
    }

    /**
     * @param array<Deal> $deals
     *
     * @return array{int, int, int, int, int, int} won this month (Rappen, deals), won this year, open
     */
    private static function countDeals(array $deals, \DateTimeImmutable $today): array
    {
        $sums = [0, 0, 0, 0, 0, 0];
        foreach ($deals as $deal) {
            $amount = $deal->amountRappen() ?? 0;

            if ($deal->stage()->isWon()) {
                $closed = $deal->closedAt()?->setTimezone(self::zurich());
                self::assertNotNull($closed);
                if ($closed->format('Y-m') === $today->format('Y-m')) {
                    $sums[0] += $amount;
                    ++$sums[1];
                }
                if ($closed->format('Y') === $today->format('Y')) {
                    $sums[2] += $amount;
                    ++$sums[3];
                }
            } elseif (!$deal->stage()->isLost()) {
                $sums[4] += $amount;
                ++$sums[5];
            }
        }

        return $sums;
    }

    /**
     * @param array{int, int, int, int} $figures
     *
     * @return list<string>
     */
    private static function invoiceRow(string $label, array $figures): array
    {
        return [$label, ...array_map(Chf::display(...), $figures)];
    }

    /**
     * @param array{int, int, int, int, int, int} $figures
     *
     * @return array{string, array{string, string}, array{string, string}, array{string, string}}
     */
    private static function dealRow(string $label, array $figures): array
    {
        return [
            $label,
            [Chf::display($figures[0]), self::deals($figures[1])],
            [Chf::display($figures[2]), self::deals($figures[3])],
            // Open deals of which none has a price: the sum is unknown, not zero.
            [0 === $figures[4] && $figures[5] > 0 ? '—' : Chf::display($figures[4]), self::deals($figures[5])],
        ];
    }

    private static function invoices(int $count): string
    {
        return 1 === $count ? '1 Rechnung' : $count.' Rechnungen';
    }

    private static function deals(int $count): string
    {
        return 1 === $count ? '1 Deal' : $count.' Deals';
    }

    /**
     * @param string $month `2026-12`
     */
    private static function monthName(string $month): string
    {
        return self::MONTHS[(int) substr($month, 5) - 1].' '.substr($month, 0, 4);
    }

    /**
     * @return list<array{string, string, string, ?string}> label, amount, number of invoices, link
     */
    private static function tiles(Crawler $crawler): array
    {
        return $crawler->filter('.stats-kpis .kpi')->each(static fn (Crawler $tile): array => [
            $tile->filter('.kpi__label')->text(),
            $tile->filter('.kpi__value')->text(),
            $tile->filter('.kpi__detail')->text(),
            $tile->filter('a.kpi__detail')->attr('href'),
        ]);
    }

    /**
     * @return list<list<string>>
     */
    private static function rows(Crawler $crawler, string $table): array
    {
        return $crawler->filter($table.' tbody tr')->each(
            static fn (Crawler $row): array => self::texts($row->filter('th, td')),
        );
    }

    /**
     * The amount and the number below it are apart, because text() would join them without a space.
     *
     * @return list<list<string|array{string, string}>>
     */
    private static function dealRows(Crawler $crawler): array
    {
        return $crawler->filter('#finance-deals-table tbody tr')->each(static fn (Crawler $row): array => [
            $row->filter('td')->first()->text(),
            ...$row->filter('td')->slice(1)->each(
                static fn (Crawler $cell): array => [$cell->innerText(), $cell->filter('.muted')->text()],
            ),
        ]);
    }

    /**
     * @return list<string>
     */
    private static function texts(Crawler $nodes): array
    {
        return $nodes->each(static fn (Crawler $node): string => $node->text());
    }

    private static function zurich(): \DateTimeZone
    {
        return new \DateTimeZone('Europe/Zurich');
    }
}
