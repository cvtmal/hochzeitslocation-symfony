<?php

declare(strict_types=1);

namespace App\Tests\Unit\Billing;

use App\Billing\Adapter\Bexio\BexioBillingSystem;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\ValueObject\ConnectionCheck;
use App\Billing\ValueObject\ConnectionSetting;
use App\Billing\ValueObject\Customer;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\Invoice;
use App\Billing\ValueObject\InvoiceDraft;
use App\Billing\ValueObject\InvoiceLine;
use App\Billing\ValueObject\InvoiceMail;
use App\Billing\ValueObject\InvoiceState;
use App\Tests\Support\Billing\FakeBexio;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Every request the adapter sends, and how it reads the answer. Shapes: Bexio's specification.
 */
final class BexioRequestsTest extends TestCase
{
    private const array CONTACT = [
        'id' => 212, 'nr' => '100045', 'contact_type_id' => 1, 'name_1' => 'Landgasthof Test AG', 'name_2' => null,
        'titel_id' => null, 'address' => 'Seeweg 5', 'street_name' => 'Seeweg', 'house_number' => '5', 'postcode' => '3700',
        'city' => 'Spiez', 'mail' => 'info@landgasthof.test', 'remarks' => 'Zahlt per Post', 'language_id' => 1, 'user_id' => 3,
        'owner_id' => 3, 'is_lead' => false, 'profile_image' => null, 'updated_at' => '2027-01-04 09:12:00',
    ];
    private const array PERSON = ['contact_type_id' => 2, 'name_1' => 'Beispiel', 'name_2' => 'Eva'] + self::CONTACT;
    private const array INVOICE = [
        'id' => 871, 'document_nr' => 'RE-00871', 'contact_id' => 212, 'total_gross' => '490.000000', 'total_net' => '490.000000',
        'total' => '529.700000', 'total_received_payments' => '400.000000', 'total_remaining_payments' => '129.700000', 'is_valid_from' => '2027-01-04',
        'is_valid_to' => '2027-02-03', 'kb_item_status_id' => 7, 'api_reference' => 'deal-1',
    ];

    public function test_check_reads_the_account_and_the_choices_of_every_setting(): void
    {
        $requests = [];
        $fake = new FakeBexio();
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests, $fake): MockResponse {
            $requests[] = $method.' '.$url;
            self::assertContains('Authorization: Bearer test-token', $options['headers']);

            return $fake($method, $url, $options);
        }, FakeBexio::URL);

        $check = FakeBexio::adapter($http, ids: ['tax_id' => null])->check();

        self::assertSame([
            'GET https://bexio.test/3.0/users/me',
            'GET https://bexio.test/2.0/company_profile',
            'GET https://bexio.test/3.0/taxes?scope=active&types=sales_tax',
            'GET https://bexio.test/2.0/accounts',
            'GET https://bexio.test/3.0/banking/accounts',
            'GET https://bexio.test/2.0/payment_type',
            'GET https://bexio.test/3.0/currencies',
            'GET https://bexio.test/2.0/language',
        ], $requests);
        self::assertEquals(new ConnectionCheck('Firma Test GmbH', 'Eva Beispiel', [
            new ConnectionSetting('user_id', '3', [3 => 'Eva Beispiel']),
            new ConnectionSetting('language_id', '1', [1 => 'Deutsch']),
            new ConnectionSetting('bank_account_id', '1', [1 => 'Hauptkonto CH9300762011623852957']),
            new ConnectionSetting('currency_id', '1', [1 => 'CHF', 2 => 'EUR']),
            new ConnectionSetting('payment_type_id', '4', [4 => 'Überweisung']),
            new ConnectionSetting('account_id', '101', [101 => '3400 Dienstleistungserlöse']),
            new ConnectionSetting('tax_id', '', [17 => '8.1% Umsatz']),
        ]), $check);
    }

    public function test_check_names_a_user_without_a_name_by_the_email(): void
    {
        $billing = $this->billing(
            self::json(['id' => 3, 'firstname' => null, 'lastname' => null, 'email' => 'eva@firma.test']),
            self::json([['id' => 1, 'name' => 'Firma Test GmbH']]),
            ...array_map(static fn (): MockResponse => self::json([]), range(1, 6)),
        );

        self::assertSame('eva@firma.test', $billing->check()->user);
    }

    public function test_search_by_name(): void
    {
        $search = self::json([self::CONTACT]);

        $customers = $this->billing($search)->searchCustomers('Landgasthof');

        self::assertRequest($search, 'POST', '/2.0/contact/search', '[{"field": "name_1", "value": "Landgasthof", "criteria": "like"}]');
        self::assertEquals([self::customer()], $customers);
    }

    public function test_search_by_email(): void
    {
        $search = self::json([]);

        $customers = $this->billing($search)->searchCustomers('info@landgasthof.test');

        self::assertRequest($search, 'POST', '/2.0/contact/search', '[{"field": "mail", "value": "info@landgasthof.test", "criteria": "="}]');
        self::assertSame([], $customers);
    }

    public function test_create_customer(): void
    {
        $create = self::json(self::CONTACT, 201);

        $customer = $this->billing($create)->createCustomer(new CustomerDetails('Landgasthof Test AG', 'Seeweg 5', '3700', 'Spiez', 'info@landgasthof.test'));

        self::assertRequest($create, 'POST', '/2.0/contact', <<<'JSON'
            {"contact_type_id": 1, "name_1": "Landgasthof Test AG", "street_name": "Seeweg 5", "postcode": "3700", "city": "Spiez",
             "mail": "info@landgasthof.test", "language_id": 1, "user_id": 3, "owner_id": 3}
            JSON);
        self::assertEquals(self::customer(), $customer);
    }

    public function test_create_customer_without_an_email_leaves_the_field_out(): void
    {
        $create = self::json(['mail' => null] + self::CONTACT, 201);

        $customer = $this->billing($create)->createCustomer(new CustomerDetails('Landgasthof Test AG', 'Seeweg 5', '3700', 'Spiez', null));

        self::assertRequest($create, 'POST', '/2.0/contact', <<<'JSON'
            {"contact_type_id": 1, "name_1": "Landgasthof Test AG", "street_name": "Seeweg 5", "postcode": "3700", "city": "Spiez",
             "language_id": 1, "user_id": 3, "owner_id": 3}
            JSON);
        self::assertNull($customer->email);
    }

    public function test_update_customer_sends_back_what_bexio_has_besides_our_fields(): void
    {
        $read = self::json(self::CONTACT);
        $update = self::json(['name_1' => 'Neu AG'] + self::CONTACT);

        $customer = $this->billing($read, $update)->updateCustomer('212', new CustomerDetails('Neu AG', 'Bergweg 7', '3600', 'Thun', null));

        self::assertRequest($read, 'GET', '/2.0/contact/212');
        self::assertRequest($update, 'POST', '/2.0/contact/212', <<<'JSON'
            {"nr": "100045", "contact_type_id": 1, "name_1": "Neu AG", "name_2": null, "street_name": "Bergweg 7", "house_number": null,
             "postcode": "3600", "city": "Thun", "mail": "info@landgasthof.test", "remarks": "Zahlt per Post", "language_id": 1,
             "user_id": 3, "owner_id": 3}
            JSON);
        self::assertSame('Neu AG', $customer->name);
    }

    public function test_update_customer_with_an_email_replaces_it(): void
    {
        $update = self::json(self::CONTACT);

        $this->billing(self::json(self::CONTACT), $update)->updateCustomer('212', new CustomerDetails('Neu AG', 'Bergweg 7', '3600', 'Thun', 'neu@landgasthof.test'));

        $body = json_decode($update->getRequestOptions()['body'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('neu@landgasthof.test', $body['mail']);
    }

    public function test_create_draft(): void
    {
        $search = self::json([]);
        $create = self::json(self::INVOICE, 201);

        $invoice = $this->billing($search, $create)->createDraft(self::draft());

        self::assertRequest($search, 'POST', '/2.0/kb_invoice/search?order_by=id_asc', '[{"field": "api_reference", "value": "deal-1", "criteria": "="}]');
        self::assertRequest($create, 'POST', '/2.0/kb_invoice', <<<'JSON'
            {"title": "Premium-Eintrag 2027", "contact_id": 212, "user_id": 3, "language_id": 1, "bank_account_id": 1, "currency_id": 1,
             "payment_type_id": 4, "mwst_type": 0, "mwst_is_net": true, "is_valid_from": "2027-01-04", "is_valid_to": "2027-02-03",
             "api_reference": "deal-1", "positions": [
                {"type": "KbPositionCustom", "amount": "1", "unit_price": "490.00", "account_id": 101, "tax_id": 17, "text": "Premium-Eintrag, 12 Monate"},
                {"type": "KbPositionCustom", "amount": "3", "unit_price": "1200.05", "account_id": 101, "tax_id": 17, "text": "Fotos"}]}
            JSON);
        self::assertEquals(self::expectedInvoice(InvoiceState::Draft), $invoice);
    }

    public function test_create_draft_returns_the_invoice_that_has_our_reference(): void
    {
        $search = self::json([['kb_item_status_id' => 8] + self::INVOICE, ['id' => 900] + self::INVOICE]);
        $http = new MockHttpClient([$search], FakeBexio::URL);

        $invoice = FakeBexio::adapter($http)->createDraft(self::draft());

        self::assertSame(1, $http->getRequestsCount());
        self::assertEquals(self::expectedInvoice(InvoiceState::Open), $invoice);
    }

    #[DataProvider('states')]
    public function test_read_invoice(int $status, InvoiceState $state): void
    {
        $read = self::json(['kb_item_status_id' => $status] + self::INVOICE);

        $invoice = $this->billing($read)->invoice('871');

        self::assertRequest($read, 'GET', '/2.0/kb_invoice/871');
        self::assertEquals(self::expectedInvoice($state), $invoice);
    }

    /**
     * @return iterable<string, array{int, InvoiceState}>
     */
    public static function states(): iterable
    {
        yield 'draft' => [7, InvoiceState::Draft];
        yield 'pending' => [8, InvoiceState::Open];
        yield 'unpaid' => [31, InvoiceState::Open];
        yield 'partial' => [16, InvoiceState::PartlyPaid];
        yield 'paid' => [9, InvoiceState::Paid];
        yield 'cancelled' => [19, InvoiceState::Cancelled];
    }

    public function test_issue_reads_the_invoice_afterwards(): void
    {
        $issue = self::json(['success' => true]);
        $read = self::json(['kb_item_status_id' => 8] + self::INVOICE);

        $invoice = $this->billing($issue, $read)->issue('871');

        self::assertRequest($issue, 'POST', '/2.0/kb_invoice/871/issue');
        self::assertRequest($read, 'GET', '/2.0/kb_invoice/871');
        self::assertEquals(self::expectedInvoice(InvoiceState::Open), $invoice);
    }

    public function test_send_adds_the_link_placeholder_and_the_pdf(): void
    {
        $send = self::json(['success' => true]);

        $this->billing($send)->send('871', new InvoiceMail('info@landgasthof.test', 'Ihre Rechnung', 'Guten Tag'));

        self::assertRequest($send, 'POST', '/2.0/kb_invoice/871/send', <<<'JSON'
            {"recipient_email": "info@landgasthof.test", "subject": "Ihre Rechnung", "message": "Guten Tag\n\n[Network Link]", "attach_pdf": true}
            JSON);
    }

    public function test_a_private_person_is_shown_with_the_first_name(): void
    {
        $customers = $this->billing(self::json([self::PERSON, ['name_2' => 'Events'] + self::CONTACT]))->searchCustomers('Beispiel');

        self::assertSame(['Eva Beispiel', 'Landgasthof Test AG'], array_column($customers, 'name'));
    }

    public function test_update_of_a_private_person_keeps_both_names(): void
    {
        $update = self::json(self::PERSON);

        $this->billing(self::json(self::PERSON), $update)->updateCustomer('212', new CustomerDetails('E. Beispiel Hochzeiten', 'Bergweg 7', '3600', 'Thun', null));

        $body = json_decode($update->getRequestOptions()['body'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(['Beispiel', 'Eva', 'Bergweg 7', '3600', 'Thun'], [$body['name_1'], $body['name_2'], $body['street_name'], $body['postcode'], $body['city']]);
    }

    public function test_read_several_invoices_ignores_the_others(): void
    {
        $search = self::json([self::INVOICE, ['id' => 872, 'kb_item_status_id' => 99] + self::INVOICE]);

        $invoices = $this->billing($search)->invoices(['900', '871', 'demo-1']);

        self::assertRequest($search, 'POST', '/2.0/kb_invoice/search?order_by=id_asc&limit=2000', '[{"field": "id", "value": "871", "criteria": ">="}]');
        self::assertEquals([self::expectedInvoice(InvoiceState::Draft)], $invoices);
    }

    public function test_no_invoice_to_read_sends_no_request(): void
    {
        $http = new MockHttpClient([], FakeBexio::URL);

        self::assertSame([], FakeBexio::adapter($http)->invoices(['demo-1']));
        self::assertSame(0, $http->getRequestsCount());
    }

    public function test_cancel_reads_the_invoice_afterwards(): void
    {
        $cancel = self::json(['success' => true]);
        $read = self::json(['kb_item_status_id' => 19] + self::INVOICE);

        $invoice = $this->billing($cancel, $read)->cancel('871');

        self::assertRequest($cancel, 'POST', '/2.0/kb_invoice/871/cancel');
        self::assertRequest($read, 'GET', '/2.0/kb_invoice/871');
        self::assertSame(InvoiceState::Cancelled, $invoice->state);
    }

    public function test_cancel_without_a_confirmation_is_refused(): void
    {
        $this->expectException(BillingRequestRefused::class);

        $this->billing(self::json(['success' => false]))->cancel('871');
    }

    public function test_delete_draft(): void
    {
        $read = self::json(self::INVOICE);
        $delete = self::json(['success' => true]);

        $this->billing($read, $delete)->deleteDraft('871');

        self::assertRequest($read, 'GET', '/2.0/kb_invoice/871');
        self::assertRequest($delete, 'DELETE', '/2.0/kb_invoice/871');
    }

    public function test_delete_without_a_confirmation_is_refused(): void
    {
        $this->expectException(BillingRequestRefused::class);

        $this->billing(self::json(self::INVOICE), self::json(['success' => false]))->deleteDraft('871');
    }

    public function test_an_issued_invoice_is_not_deleted(): void
    {
        $http = new MockHttpClient([self::json(['kb_item_status_id' => 8] + self::INVOICE)], FakeBexio::URL);

        try {
            FakeBexio::adapter($http)->deleteDraft('871');
            self::fail('The invoice is issued.');
        } catch (BillingRequestRefused) {
            self::assertSame(1, $http->getRequestsCount());
        }
    }

    public function test_pdf(): void
    {
        $pdf = self::json(['name' => 'document-00871.pdf', 'size' => 9, 'mime' => 'application/pdf', 'content' => 'JVBERi0xLjcK']);

        self::assertSame("%PDF-1.7\n", $this->billing($pdf)->pdf('871'));
        self::assertRequest($pdf, 'GET', '/2.0/kb_invoice/871/pdf');
    }

    #[DataProvider('brokenPdfs')]
    public function test_a_broken_pdf_is_no_answer(string $content): void
    {
        $this->expectException(BillingUnavailable::class);

        $this->billing(self::json(['content' => $content]))->pdf('871');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function brokenPdfs(): iterable
    {
        yield 'no base64' => ['%%%'];
        yield 'another file' => [base64_encode('<html>')];
    }

    public function test_the_last_payment_is_the_latest_day(): void
    {
        $payments = self::json([['id' => 55, 'date' => '2027-01-20'], ['id' => 56, 'date' => '2027-02-02'], ['id' => 57, 'date' => '2027-01-31']]);

        self::assertSame('2027-02-02', $this->billing($payments)->lastPaymentOn('871')?->format('Y-m-d'));
        self::assertRequest($payments, 'GET', '/2.0/kb_invoice/871/payment');
        self::assertNull($this->billing(self::json([]))->lastPaymentOn('871'));
    }

    private function billing(MockResponse ...$responses): BexioBillingSystem
    {
        return FakeBexio::adapter(new MockHttpClient($responses, FakeBexio::URL));
    }

    private static function assertRequest(MockResponse $response, string $method, string $path, ?string $json = null): void
    {
        $options = $response->getRequestOptions();

        self::assertSame($method.' '.FakeBexio::URL.$path, $response->getRequestMethod().' '.$response->getRequestUrl());
        self::assertContains('Authorization: Bearer test-token', $options['headers']);

        if (null === $json) {
            self::assertEmpty($options['body'] ?? '');

            return;
        }

        self::assertContains('Content-Type: application/json', $options['headers']);
        self::assertJsonStringEqualsJsonString($json, $options['body']);
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private static function json(array $body, int $status = 200): MockResponse
    {
        return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR), ['http_code' => $status]);
    }

    private static function customer(): Customer
    {
        return new Customer('212', 'Landgasthof Test AG', 'info@landgasthof.test', 'Seeweg 5', '3700', 'Spiez');
    }

    private static function draft(): InvoiceDraft
    {
        return new InvoiceDraft(
            '212',
            'deal-1',
            'Premium-Eintrag 2027',
            [new InvoiceLine('Premium-Eintrag, 12 Monate', 1, 49000), new InvoiceLine('Fotos', 3, 120005)],
            new \DateTimeImmutable('2027-01-04'),
            new \DateTimeImmutable('2027-02-03'),
        );
    }

    private static function expectedInvoice(InvoiceState $state): Invoice
    {
        return new Invoice('871', 'RE-00871', $state, 52970, 40000, 12970, new \DateTimeImmutable('2027-01-04'), new \DateTimeImmutable('2027-02-03'));
    }
}
