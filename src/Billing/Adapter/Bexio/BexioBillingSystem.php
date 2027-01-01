<?php

declare(strict_types=1);

namespace App\Billing\Adapter\Bexio;

use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\Port\BillingSystem;
use App\Billing\ValueObject\ConnectionCheck;
use App\Billing\ValueObject\ConnectionSetting;
use App\Billing\ValueObject\Customer;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\Invoice;
use App\Billing\ValueObject\InvoiceDraft;
use App\Billing\ValueObject\InvoiceLine;
use App\Billing\ValueObject\InvoiceMail;
use App\Billing\ValueObject\InvoiceState;

/**
 * Bexio's REST API (https://docs.bexio.com). Written from its specification, not yet run against Bexio.
 */
final class BexioBillingSystem implements BillingSystem
{
    private const int COMPANY = 1;
    private const int EARNINGS = 1;
    /** Bexio adds the VAT to the prices. */
    private const int VAT_ADDED = 0;
    /** Bexio puts the address of the invoice here and refuses a mail without it. */
    private const string LINK_PLACEHOLDER = '[Network Link]';
    /** Bexio's answer has them, its update does not take them. */
    private const array READ_ONLY_CONTACT_FIELDS = ['id', 'address', 'is_lead', 'updated_at', 'profile_image', 'titel_id'];

    public function __construct(
        private readonly BexioClient $client,
        private readonly BexioConfig $config,
    ) {
    }

    public function check(): ConnectionCheck
    {
        $user = new BexioRecord($this->client->request('GET', '/3.0/users/me'));
        $company = $this->records('GET', '/2.0/company_profile')[0]
            ?? throw BillingUnavailable::because('The answer has no company.');
        $taxes = $this->records('GET', '/3.0/taxes?scope=active&types=sales_tax');
        $accounts = array_filter(
            $this->records('GET', '/2.0/accounts'),
            static fn (BexioRecord $account): bool => $account->isTrue('is_active') && self::EARNINGS === $account->int('account_type'),
        );
        $bankAccounts = $this->records('GET', '/3.0/banking/accounts');
        $paymentTypes = $this->records('GET', '/2.0/payment_type');
        $currencies = $this->records('GET', '/3.0/currencies');
        $languages = $this->records('GET', '/2.0/language');

        $name = trim($user->textOrNull('firstname').' '.$user->textOrNull('lastname'));
        $userLabel = '' !== $name ? $name : $user->text('email');
        $choices = [
            'BEXIO_USER_ID' => [$user->id() => $userLabel],
            'BEXIO_LANGUAGE_ID' => self::choices($languages, 'name'),
            'BEXIO_BANK_ACCOUNT_ID' => self::choices($bankAccounts, 'name', 'iban_nr'),
            'BEXIO_CURRENCY_ID' => self::choices($currencies, 'name'),
            'BEXIO_PAYMENT_TYPE_ID' => self::choices($paymentTypes, 'name'),
            'BEXIO_ACCOUNT_ID' => self::choices($accounts, 'account_no', 'name'),
            'BEXIO_TAX_ID' => self::choices($taxes, 'display_name'),
        ];

        $settings = [];
        foreach ($this->config->settings() as $variable => $value) {
            $settings[] = new ConnectionSetting($variable, $value, $choices[$variable]);
        }

        return new ConnectionCheck($company->text('name'), $userLabel, $settings);
    }

    public function searchCustomers(string $nameOrEmail): array
    {
        $condition = str_contains($nameOrEmail, '@')
            ? ['field' => 'mail', 'value' => $nameOrEmail, 'criteria' => '=']
            : ['field' => 'name_1', 'value' => $nameOrEmail, 'criteria' => 'like'];

        return array_map(self::customer(...), $this->records('POST', '/2.0/contact/search', [$condition]));
    }

    public function createCustomer(CustomerDetails $details): Customer
    {
        $ids = $this->config->ids('BEXIO_USER_ID', 'BEXIO_LANGUAGE_ID');

        return self::customer(new BexioRecord($this->client->request('POST', '/2.0/contact', [
            'contact_type_id' => self::COMPANY,
            'language_id' => $ids['BEXIO_LANGUAGE_ID'],
            'user_id' => $ids['BEXIO_USER_ID'],
            'owner_id' => $ids['BEXIO_USER_ID'],
            ...self::contactFields($details),
        ])));
    }

    public function updateCustomer(string $reference, CustomerDetails $details): Customer
    {
        $path = '/2.0/contact/'.self::id($reference);
        // Bexio may clear a field that is left out, so what was set by hand there goes back as it was read.
        $stored = array_diff_key($this->client->request('GET', $path), array_flip(self::READ_ONLY_CONTACT_FIELDS));

        return self::customer(new BexioRecord($this->client->request('POST', $path, [
            ...$stored,
            'house_number' => null,
            ...self::contactFields($details),
        ])));
    }

    public function createDraft(InvoiceDraft $draft): Invoice
    {
        $customerId = self::id($draft->customerReference);
        $ids = $this->config->ids(...array_keys($this->config->settings()));

        $existing = $this->records('POST', '/2.0/kb_invoice/search?order_by=id_asc', [
            ['field' => 'api_reference', 'value' => $draft->ownReference, 'criteria' => '='],
        ])[0] ?? null;

        if (null !== $existing) {
            return self::toInvoice($existing);
        }

        return self::toInvoice(new BexioRecord($this->client->request('POST', '/2.0/kb_invoice', [
            'title' => $draft->title,
            'contact_id' => $customerId,
            'user_id' => $ids['BEXIO_USER_ID'],
            'language_id' => $ids['BEXIO_LANGUAGE_ID'],
            'bank_account_id' => $ids['BEXIO_BANK_ACCOUNT_ID'],
            'currency_id' => $ids['BEXIO_CURRENCY_ID'],
            'payment_type_id' => $ids['BEXIO_PAYMENT_TYPE_ID'],
            'mwst_type' => self::VAT_ADDED,
            'mwst_is_net' => true,
            'is_valid_from' => $draft->date->format('Y-m-d'),
            'is_valid_to' => $draft->dueOn->format('Y-m-d'),
            'api_reference' => $draft->ownReference,
            'positions' => array_map(static fn (InvoiceLine $line): array => [
                'type' => 'KbPositionCustom',
                'amount' => (string) $line->quantity,
                'unit_price' => number_format($line->unitPriceRappen / 100, 2, '.', ''),
                'account_id' => $ids['BEXIO_ACCOUNT_ID'],
                'tax_id' => $ids['BEXIO_TAX_ID'],
                'text' => $line->text,
            ], $draft->lines),
        ])));
    }

    public function invoice(string $reference): Invoice
    {
        return self::toInvoice(new BexioRecord($this->client->request('GET', '/2.0/kb_invoice/'.self::id($reference))));
    }

    public function issue(string $reference): Invoice
    {
        $this->act('/2.0/kb_invoice/'.self::id($reference).'/issue');

        return $this->invoice($reference);
    }

    public function send(string $reference, InvoiceMail $mail): void
    {
        $this->act('/2.0/kb_invoice/'.self::id($reference).'/send', [
            'recipient_email' => $mail->to,
            'subject' => $mail->subject,
            'message' => $mail->text."\n\n".self::LINK_PLACEHOLDER,
            'attach_pdf' => true,
        ]);
    }

    /**
     * @param array<string, mixed>|null $json
     */
    private function act(string $path, ?array $json = null): void
    {
        if (!(new BexioRecord($this->client->request('POST', $path, $json)))->isTrue('success')) {
            throw BillingRequestRefused::because('It did not confirm the action.');
        }
    }

    /**
     * @param list<array<string, string>>|null $json
     *
     * @return list<BexioRecord>
     */
    private function records(string $method, string $path, ?array $json = null): array
    {
        $records = [];
        foreach ($this->client->request($method, $path, $json) as $fields) {
            $records[] = \is_array($fields)
                ? new BexioRecord($fields)
                : throw BillingUnavailable::because('The answer is not a list of records.');
        }

        return $records;
    }

    private static function id(string $reference): int
    {
        return ctype_digit($reference) ? (int) $reference : throw BillingRequestRefused::unknownReference($reference);
    }

    /**
     * @param array<array-key, BexioRecord> $records
     *
     * @return array<array-key, string>
     */
    private static function choices(array $records, string ...$labelKeys): array
    {
        $choices = [];
        foreach ($records as $record) {
            $choices[$record->id()] = implode(' ', array_filter(array_map($record->textOrNull(...), $labelKeys)));
        }

        return $choices;
    }

    /**
     * @return array<string, string>
     */
    private static function contactFields(CustomerDetails $details): array
    {
        $fields = [
            'name_1' => $details->name,
            // Bexio has a field for the house number; we have one street line and do not split it.
            'street_name' => $details->street,
            'postcode' => $details->postcode,
            'city' => $details->city,
        ];

        return null === $details->email ? $fields : [...$fields, 'mail' => $details->email];
    }

    private static function customer(BexioRecord $contact): Customer
    {
        return new Customer(
            $contact->id(),
            $contact->text('name_1'),
            $contact->textOrNull('mail'),
            $contact->textOrNull('address'),
            $contact->textOrNull('postcode'),
            $contact->textOrNull('city'),
        );
    }

    private static function toInvoice(BexioRecord $invoice): Invoice
    {
        $status = $invoice->int('kb_item_status_id');

        return new Invoice(
            $invoice->id(),
            $invoice->text('document_nr'),
            match ($status) {
                7 => InvoiceState::Draft,
                8, 31 => InvoiceState::Open,
                16 => InvoiceState::PartlyPaid,
                9 => InvoiceState::Paid,
                19 => InvoiceState::Cancelled,
                default => throw BillingUnavailable::because(\sprintf('The invoice has the unknown status %d.', $status)),
            },
            // Not total_gross: in Bexio that is the amount without VAT.
            $invoice->rappen('total'),
            $invoice->rappen('total_remaining_payments'),
            $invoice->day('is_valid_from'),
            $invoice->day('is_valid_to'),
        );
    }
}
