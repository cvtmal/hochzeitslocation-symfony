<?php

declare(strict_types=1);

namespace App\Billing\Port;

use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\ValueObject\ConnectionCheck;
use App\Billing\ValueObject\Customer;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\Invoice;
use App\Billing\ValueObject\InvoiceDraft;
use App\Billing\ValueObject\InvoiceMail;

/**
 * Customers and invoices in the external billing system.
 *
 * Every method may throw these three:
 *  - {@see BillingNotConfigured}: the owner must act, do not repeat;
 *  - {@see BillingUnavailable}: repeat later, but a write may have happened, so read at the method what to do first;
 *  - {@see BillingRequestRefused}: this request is wrong, do not repeat it unchanged.
 */
interface BillingSystem
{
    public function check(): ConnectionCheck;

    /**
     * A term with an @ finds the exact e-mail address, any other term a part of the name.
     *
     * @return list<Customer>
     */
    public function searchCustomers(string $nameOrEmail): array;

    /**
     * After BillingUnavailable, search again before repeating: the customer may exist.
     */
    public function createCustomer(CustomerDetails $details): Customer;

    /**
     * An e-mail of null keeps the stored one.
     */
    public function updateCustomer(string $reference, CustomerDetails $details): Customer;

    /**
     * May be repeated: an existing invoice with the same ownReference is returned as it is, whatever its state.
     */
    public function createDraft(InvoiceDraft $draft): Invoice;

    public function invoice(string $reference): Invoice;

    /**
     * After BillingUnavailable, read the invoice before repeating: it may be issued.
     */
    public function issue(string $reference): Invoice;

    /**
     * Issue the invoice first. The billing system adds its own link to the invoice.
     * After BillingUnavailable the mail may be out, so a person decides whether to repeat.
     */
    public function send(string $reference, InvoiceMail $mail): void;
}
