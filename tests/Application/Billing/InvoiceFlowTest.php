<?php

declare(strict_types=1);

namespace App\Tests\Application\Billing;

use App\Crm\Entity\Company;
use App\Crm\Entity\Deal;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Tests\Support\Billing\ShowsInvoiceScreens;
use App\Venues\ValueObject\Package;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

use function Zenstruck\Foundry\Persistence\save;

/**
 * An invoice from the deal to the payment (S35), only by what the pages offer: links, buttons and prefilled forms.
 */
final class InvoiceFlowTest extends WebTestCase
{
    use Factories;
    use ShowsInvoiceScreens;

    public function test_from_the_deal_to_the_payment(): void
    {
        $deal = self::deal();

        $this->saveFrom(self::dealUrl($deal));
        $this->assertLeadsTo($url = self::address($id = $this->newest()), 'Die Rechnung ist gespeichert.');
        self::assertSame($deal->id(), $this->column('deal_id', $id));

        $form = $this->client->clickLink('Bearbeiten')->filter('form.content-editor')->form();
        $this->client->submit($form, ['invoice[title]' => 'Premium 2027', 'invoice[lines][0][unitPrice]' => '490']);
        $crawler = $this->assertLeadsTo($url, 'Die Rechnung ist gespeichert.');
        self::assertStringContainsString('CHF 529.70', $crawler->filter('.billing-totals')->text());

        $this->transfer($url);
        $this->assertState('open', $id);
        $customer = $this->elsewhere->searchCustomers('Seeblick Events AG');
        self::assertCount(1, $customer);
        self::assertSame(['Seestrasse 1', '8000', 'Zürich', 'info@seeblick.example.ch'], [$customer[0]->street, $customer[0]->postcode, $customer[0]->city, $customer[0]->email]);

        $this->client->clickLink('Senden');
        $this->client->submitForm('Senden');
        $this->assertLeadsTo($url, 'Die Rechnung ist an info@seeblick.example.ch gesendet.');

        $this->elsewhere->recordPayment('1', 52970, new \DateTimeImmutable('2027-01-20'));
        $this->client->submitForm('Stand abrufen');
        $crawler = $this->assertLeadsTo($url, 'Die Rechnung ist auf dem neusten Stand.');
        self::assertSame('Bezahlt', $crawler->filter('.record-header .pill')->text());
        self::assertStringContainsString('20.01.2027', $crawler->filter('[aria-labelledby="invoice-facts"]')->text());

        $this->client->clickLink('PDF');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=Rechnung-RE-00001.pdf');

        $this->open(self::dealUrl($deal));
        $crawler = $this->client->clickLink('RE-00001');
        self::assertResponseIsSuccessful();
        self::assertSame('RE-00001', $crawler->filter('h1')->text());

        self::assertSame(
            ['created', 'changed', 'customer_linked', 'transfer', 'sent'],
            $this->connection->fetchFirstColumn("SELECT changes->>'action' FROM admin_audit_log WHERE subject_type = 'invoice' AND subject_id = ? ORDER BY id", [$id]),
        );
    }

    public function test_a_deal_with_a_cancelled_a_deleted_and_a_second_invoice(): void
    {
        $deal = self::deal();

        $this->saveFrom(self::dealUrl($deal));
        $cancelled = $this->newest();
        $this->client->followRedirect();
        $this->transfer(self::address($cancelled));
        $this->client->submit($this->client->getCrawler()->filter('form[name="cancel_invoice"]')->form());
        $this->assertLeadsTo(self::address($cancelled), 'Die Rechnung ist storniert.');

        // A cancelled invoice is no reason to ask whether another one is meant.
        self::assertCount(0, $this->saveFrom(self::dealUrl($deal))->filter('#invoice-existing'));
        $deleted = $this->newest();
        $this->client->submit($this->client->followRedirect()->filter('form[name="delete_invoice"]')->form());
        $this->assertLeadsTo('/admin/rechnungen', 'ist gelöscht.');
        self::assertFalse($this->column('state', $deleted));

        self::assertCount(0, $this->saveFrom(self::dealUrl($deal))->filter('#invoice-existing'));
        $first = $this->newest();
        self::assertCount(1, $this->saveFrom(self::dealUrl($deal))->filter('#invoice-existing'));
        $second = $this->newest();

        self::assertSame(
            [self::address($second), self::address($first), self::address($cancelled)],
            $this->open(self::dealUrl($deal))->filter('#rechnungen li a')->each(static fn (Crawler $link): string => (string) $link->attr('href')),
        );
    }

    public function test_from_the_location_without_a_deal(): void
    {
        $deal = self::deal();
        $company = $deal->company();

        $this->saveFrom('/admin/crm/locations/'.$company->id(), ['invoice[title]' => 'Inserat', 'invoice[lines][0][text]' => 'Inserat', 'invoice[lines][0][unitPrice]' => '100']);

        $id = $this->newest();
        $this->assertLeadsTo(self::address($id), 'Die Rechnung ist gespeichert.');
        self::assertSame([$company->id(), null], [$this->column('company_id', $id), $this->column('deal_id', $id)]);
        self::assertCount(0, $this->open(self::dealUrl($deal))->filter('#rechnungen li'));
    }

    /**
     * «Rechnung erstellen» on a page of the CRM, then «Speichern».
     *
     * @param array<string, string> $values
     *
     * @return Crawler the page with the empty form
     */
    private function saveFrom(string $url, array $values = []): Crawler
    {
        $this->open($url);
        $page = $this->client->clickLink('Rechnung erstellen');
        self::assertResponseIsSuccessful();

        $this->client->submit($page->filter('form.content-editor')->form(), $values);
        self::assertResponseStatusCodeSame(303);

        return $page;
    }

    /**
     * From the page of the draft that is open, to a new customer.
     */
    private function transfer(string $url): void
    {
        $form = $this->client->clickLink('Übertragen')->filter('#transfer-form')->form();
        $this->client->submit($form, ['transfer[customer]' => 'neu']);
        $this->assertLeadsTo($url, 'Jetzt kannst du sie senden.');
    }

    private function newest(): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM billing_invoices ORDER BY id DESC LIMIT 1');
        self::assertIsString($id);

        return $id;
    }

    private static function dealUrl(Deal $deal): string
    {
        return '/admin/crm/deals/'.$deal->id();
    }

    private static function deal(): Deal
    {
        return DealFactory::createOne(['company' => self::company(), 'package' => Package::Premium, 'amountRappen' => 120_000]);
    }

    private static function company(): Company
    {
        $company = CompanyFactory::createOne(['name' => 'Seeblick Events']);
        $company->changeLegalName('Seeblick Events AG');
        $company->changeAddress('Seestrasse 1, 8000 Zürich');
        $company->changeEmail('info@seeblick.example.ch');
        save($company);

        return $company;
    }
}
