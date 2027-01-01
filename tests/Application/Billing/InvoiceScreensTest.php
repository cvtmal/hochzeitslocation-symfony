<?php

declare(strict_types=1);

namespace App\Tests\Application\Billing;

use App\Billing\Entity\BillingInvoice;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\ReadModel\InvoiceListQuery;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Factory\BillingInvoiceFactory;
use App\Tests\Application\Crm\ForgedPosts;
use App\Tests\Support\Billing\ShowsInvoiceScreens;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * The list «Rechnungen» (S35) and «Alle Stände abrufen». The other pages have a test class each: {@see InvoiceFormTest},
 * {@see InvoiceRecordTest}, {@see InvoiceTransferScreenTest}, {@see InvoiceSendScreenTest}.
 */
final class InvoiceScreensTest extends WebTestCase
{
    use Factories;
    use ForgedPosts;
    use ShowsInvoiceScreens;

    private const string LIST = '/admin/rechnungen';

    public function test_without_an_invoice_the_list_says_how_to_start(): void
    {
        $crawler = $this->open(self::LIST);
        self::assertStringContainsString('Schreib die erste mit «Neue Rechnung».', $crawler->filter('#invoice-list .empty')->text());
        self::assertSame(self::LIST.'/neu', $crawler->selectLink('Neue Rechnung')->attr('href'));

        self::assertStringContainsString('Mit diesem Status gibt es zurzeit keine.', $this->open(self::LIST.'?status=paid')->filter('#invoice-list .empty')->text());
    }

    public function test_each_tab_shows_its_count_and_its_invoices(): void
    {
        $this->oneOfEachState();

        $crawler = $this->open(self::LIST);
        self::assertSame(['Alle6', 'Entwürfe2', 'Offen2', 'Bezahlt1', 'Storniert1'], $crawler->filter('.tabs .tab')->each(static fn (Crawler $tab): string => $tab->text()));
        self::assertSame('Alle6', $crawler->filter('.tab[aria-current="page"]')->text());

        foreach ([
            'Entwürfe' => ['Übertragung', 'Entwurf'],
            'Offen' => ['RE-00002', 'RE-00001'],
            'Bezahlt' => ['RE-00003'],
            'Storniert' => ['RE-00004'],
            'Alle' => ['Übertragung', 'Entwurf', 'RE-00004', 'RE-00003', 'RE-00002', 'RE-00001'],
        ] as $tab => $names) {
            $crawler = $this->client->click($crawler->filter('.tabs')->selectLink($tab.\count($names))->link());

            self::assertResponseIsSuccessful();
            self::assertSame($tab.\count($names), $crawler->filter('.tab[aria-current="page"]')->text());
            self::assertSame($names, $crawler->filter('#invoice-list .crm-list__link')->each(static fn (Crawler $link): string => $link->text()));
        }
    }

    public function test_a_row_shows_amounts_days_and_state(): void
    {
        $this->oneOfEachState();

        $crawler = $this->open(self::LIST);

        $customer = 'Schloss Beispiel AG';
        self::assertSame([
            ['Übertragung', $customer, '06.01.2026', '05.02.2026', 'CHF 529.70', '—', 'Übertragung offen'],
            ['Entwurf', $customer, '05.01.2026', '04.02.2026', 'CHF 529.70', '—', 'Entwurf'],
            ['RE-00004 Storno', $customer, '04.01.2026', '03.02.2026', 'CHF 529.70', '—', 'Storniert'],
            ['RE-00003 Bezahlt', $customer, '03.01.2026', '02.02.2026', 'CHF 529.70', 'CHF 0', 'Bezahlt'],
            ['RE-00002 Teil', $customer, '02.01.2026', '01.02.2026', 'CHF 529.70', 'CHF 429.70', 'Teilweise bezahlt Überfällig'],
            ['RE-00001 Offen', $customer, '01.01.2026', '31.01.2026', 'CHF 529.70', 'CHF 529.70', 'Offen Überfällig'],
        ], $crawler->filter('#invoice-list tbody tr')->each(
            static fn (Crawler $row): array => $row->filter('td')->each(static fn (Crawler $cell): string => str_replace("\u{a0}", ' ', $cell->text())),
        ));
        self::assertCount(2, $crawler->filter('#invoice-list .pill--red'));
    }

    public function test_an_invoice_that_is_not_due_yet_is_not_overdue(): void
    {
        $id = BillingInvoiceFactory::new()->issued('1', 'RE-00001')->create()->id();

        self::assertSame('Offen', $this->open(self::LIST)->filter('#invoice-list tbody td:last-child')->text());
        self::assertCount(0, $this->open(self::address($id))->filter('.pill--red'));
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('oddQueries')]
    public function test_an_odd_query_shows_the_first_page_of_all(array $query): void
    {
        $this->oneOfEachState();

        $this->client->request('GET', self::LIST, $query);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.tab[aria-current="page"]', 'Alle6');
        self::assertCount(6, $this->client->getCrawler()->filter('#invoice-list tbody tr'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function oddQueries(): iterable
    {
        yield 'an unknown state' => [['status' => 'bezahlt']];
        yield 'a state that is no tab' => [['status' => 'transferring']];
        yield 'invalid UTF-8' => [['status' => "\xff", 'page' => "\xff"]];
        yield 'arrays' => [['status' => ['paid'], 'page' => ['2']]];
        yield 'a page that is no number' => [['page' => 'zwei']];
        yield 'a page below the first' => [['page' => '-1']];
        yield 'a page beyond the last' => [['page' => (string) \PHP_INT_MAX]];
        yield 'a page beyond an integer' => [['page' => '99999999999999999999']];
    }

    public function test_the_second_page_stays_in_its_tab(): void
    {
        BillingInvoiceFactory::createOne(['title' => 'Die älteste', 'issuedOn' => new \DateTimeImmutable('2026-01-01')]);
        BillingInvoiceFactory::createMany(InvoiceListQuery::PER_PAGE);
        BillingInvoiceFactory::new()->issued('1', 'RE-00001')->create(['issuedOn' => new \DateTimeImmutable('2025-01-01')]);

        $crawler = $this->open(self::LIST.'?status=draft');
        self::assertCount(50, $crawler->filter('#invoice-list tbody tr'));
        self::assertStringContainsString('1 – 50 von 51', $crawler->filter('.pagination')->text());

        $crawler = $this->client->click($crawler->filter('.pagination a[rel="next"]')->link());

        self::assertResponseIsSuccessful();
        self::assertSame('Entwürfe51', $crawler->filter('.tab[aria-current="page"]')->text());
        self::assertSame(['Die älteste'], $crawler->filter('#invoice-list .crm-list__link')->each(static fn (Crawler $link): string => $link->text()));
        self::assertCount(0, $crawler->filter('.pagination a[rel="next"]'));
    }

    public function test_all_open_invoices_are_fetched_at_once(): void
    {
        $paid = $this->issued();
        $open = $this->issued();
        $this->elsewhere->recordPayment('1', 52970, new \DateTimeImmutable('2027-01-20'));

        $this->refreshAll();

        $crawler = $this->assertLeadsTo(self::LIST, 'Alle offenen Rechnungen sind auf dem neusten Stand.');
        self::assertSame(['Alle2', 'Entwürfe0', 'Offen1', 'Bezahlt1', 'Storniert0'], $crawler->filter('.tabs .tab')->each(static fn (Crawler $tab): string => $tab->text()));
        $this->assertState('paid', $paid);
        $this->assertState('open', $open);
        self::assertSame(1, $this->billing->calls('invoices'));
    }

    public function test_an_invoice_that_is_gone_over_there_is_named_and_the_others_are_fetched(): void
    {
        $known = $this->issued();
        $this->elsewhere->recordPayment('1', 52970, new \DateTimeImmutable('2027-01-20'));
        $gone = BillingInvoiceFactory::new()->issued('99', 'RE-00099')->create()->id();

        $this->refreshAll();

        $this->assertLeadsTo(self::LIST, 'In Bexio nicht gefunden: RE-00099.');
        $this->assertState('paid', $known);
        $this->assertState('open', $gone);
    }

    public function test_a_failed_fetch_of_all_is_a_message(): void
    {
        $id = $this->issued();
        $this->elsewhere->recordPayment('1', 52970, new \DateTimeImmutable('2027-01-20'));
        $this->billing->failNext('invoices', BillingUnavailable::because('Timeout.'));

        $this->refreshAll();

        $this->assertLeadsTo(self::LIST, 'Bexio antwortet gerade nicht.');
        $this->assertState('open', $id);
    }

    /**
     * @param array<string, string> $token
     * @param array<string, string> $server
     */
    #[DataProvider('forgedPosts')]
    public function test_a_forged_post_fetches_nothing(array $token, array $server): void
    {
        $this->issued();

        $this->client->request('POST', self::LIST.'/abrufen', ['refresh_invoices' => $token], server: $server);

        $this->assertLeadsTo(self::LIST, 'Das hat nicht geklappt.');
        self::assertSame(0, $this->billing->calls('invoices'));
    }

    private function refreshAll(): void
    {
        $this->open(self::LIST);
        $this->client->submitForm('Alle Stände abrufen');
    }

    /**
     * From the oldest to the newest: open, partly paid, paid, cancelled, draft, transferring. CHF 529.70 each.
     */
    private function oneOfEachState(): void
    {
        $invoice = BillingInvoiceFactory::new()->withLines([new InvoiceLineInput('Premium 2027', 1, 49000)]);
        $paidOn = new \DateTimeImmutable('2026-01-20');

        foreach ([
            'Offen' => $invoice->issued('1', 'RE-00001'),
            'Teil' => $invoice->issued('2', 'RE-00002')->paid($paidOn, 10000),
            'Bezahlt' => $invoice->issued('3', 'RE-00003')->paid($paidOn),
            'Storno' => $invoice->issued('4', 'RE-00004')->cancelled(),
            'Entwurf' => $invoice,
            'Übertragung' => $invoice->afterInstantiate(static fn (BillingInvoice $draft) => $draft->beginTransfer(new \DateTimeImmutable())),
        ] as $title => $factory) {
            $issuedOn = isset($issuedOn) ? $issuedOn->modify('+1 day') : new \DateTimeImmutable('2026-01-01');
            $factory->create(['title' => $title, 'issuedOn' => $issuedOn, 'dueOn' => $issuedOn->modify('+30 days')]);
        }
    }
}
