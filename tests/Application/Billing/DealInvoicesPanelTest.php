<?php

declare(strict_types=1);

namespace App\Tests\Application\Billing;

use App\Admin\ValueObject\AdminRole;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Crm\Entity\Deal;
use App\Factory\BillingInvoiceFactory;
use App\Factory\DealFactory;
use App\Tests\Support\Admin\AdminSession;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * What the CRM's pages show of `Billing`: the card «Rechnungen» on a deal and the action «Rechnung erstellen».
 */
final class DealInvoicesPanelTest extends WebTestCase
{
    use AdminSession;
    use Factories;

    public function test_an_admin_sees_every_invoice_of_the_deal_newest_first(): void
    {
        $this->logInAs(AdminRole::Admin);
        $deal = DealFactory::createOne();
        $lines = [new InvoiceLineInput('Paket Premium', 1, 65000)];
        $of = BillingInvoiceFactory::new()->withLines($lines);
        $cancelled = $of->issued('demo-1', 'RE-00001')->cancelled()->create($this->on($deal, '2026-03-02'));
        $open = $of->issued('demo-2', 'RE-00002')->create($this->on($deal, '2026-03-09'));
        $draft = $of->create(['title' => 'Entwurf Premium'] + $this->on($deal, '2026-04-01'));
        $of->create(['title' => 'Andere Rechnung'] + $this->on(DealFactory::createOne(), '2026-04-02'));

        $panel = $this->dealPage($deal)->filter('#rechnungen');

        self::assertSame('Rechnungen (3)', $panel->filter('h2')->text());
        self::assertSame([
            ['Entwurf Premium', '/admin/rechnungen/'.$draft->id(), '01.04.2026', 'Entwurf', 'CHF 702.65'],
            ['RE-00002', '/admin/rechnungen/'.$open->id(), '09.03.2026', 'Offen Überfällig', 'CHF 702.65'],
            ['RE-00001', '/admin/rechnungen/'.$cancelled->id(), '02.03.2026', 'Storniert', 'CHF 702.65'],
        ], $panel->filter('li')->each(static fn (Crawler $row): array => [
            $row->filter('a')->text(),
            $row->filter('a')->attr('href'),
            $row->filter('.crm-side__detail')->text(),
            $row->filter('.deal-side__facts > span')->first()->text(),
            str_replace("\u{a0}", ' ', $row->filter('.deal-side__amount')->text()),
        ]));
    }

    public function test_a_deal_without_an_invoice_says_so(): void
    {
        $this->logInAs(AdminRole::Admin);

        $panel = $this->dealPage(DealFactory::createOne())->filter('#rechnungen');

        self::assertSame('Rechnungen (0)', $panel->filter('h2')->text());
        self::assertSame('Noch keine Rechnungen.', $panel->filter('.crm-side__empty')->text());
    }

    public function test_a_mitarbeiter_sees_nothing_of_it(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::createOne();
        BillingInvoiceFactory::new()->issued('demo-1', 'RE-00001')->create($this->on($deal, '2026-03-02'));

        foreach (['/admin/crm/deals/'.$deal->id(), '/admin/crm/locations/'.$deal->company()->id()] as $url) {
            $page = $this->client->request('GET', $url);

            self::assertResponseIsSuccessful();
            self::assertStringNotContainsString('RE-00001', $page->html());
            self::assertCount(0, $page->filter('#rechnungen, a[href^="/admin/rechnungen"]'), $url);
        }
    }

    public function test_an_admin_starts_an_invoice_from_the_deal_and_from_its_location(): void
    {
        $this->logInAs(AdminRole::Admin);
        $deal = DealFactory::createOne();
        $company = $deal->company()->id();

        foreach ([
            '/admin/crm/deals/'.$deal->id() => '/admin/rechnungen/neu?deal='.$deal->id(),
            '/admin/crm/locations/'.$company => '/admin/rechnungen/neu?company='.$company,
        ] as $url => $target) {
            $page = $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSame($target, $page->filter('a.dropdown__item')->selectLink('Rechnung erstellen')->attr('href'));

            $this->client->request('GET', $target);
            self::assertResponseIsSuccessful();
        }
    }

    private function dealPage(Deal $deal): Crawler
    {
        $page = $this->client->request('GET', '/admin/crm/deals/'.$deal->id());
        self::assertResponseIsSuccessful();

        return $page;
    }

    /**
     * @return array<string, mixed>
     */
    private function on(Deal $deal, string $day): array
    {
        $issuedOn = new \DateTimeImmutable($day);

        return ['companyId' => $deal->company()->id(), 'dealId' => $deal->id(), 'issuedOn' => $issuedOn, 'dueOn' => $issuedOn->modify('+30 days')];
    }
}
