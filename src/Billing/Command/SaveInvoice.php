<?php

declare(strict_types=1);

namespace App\Billing\Command;

use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Billing\ValueObject\InvoicePrefill;
use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Creates or rewrites an invoice that is still a draft (S35). The id comes from EntityId::generate() before dispatch
 * for a new one. Location and deal are fixed at creation: a change ignores them.
 */
final readonly class SaveInvoice implements AuditableCommand
{
    public const int DAYS_TO_PAY = 30;

    /**
     * @param list<InvoiceLineInput> $lines    1 to 20, in their order
     * @param string|null            $loadedAt `billing_invoices.updated_at` in Unix seconds when the invoice was read; null: a new invoice
     */
    public function __construct(
        public string $id,
        public string $companyId,
        public ?string $dealId,
        public CustomerDetails $customer,
        public string $title,
        public \DateTimeImmutable $issuedOn,
        public \DateTimeImmutable $dueOn,
        public array $lines,
        public ?string $loadedAt = null,
    ) {
    }

    /**
     * The invoice the form of a new one would save unchanged: issued today in Zurich, one line.
     *
     * @param InvoicePrefill $prefill a complete one ({@see InvoicePrefill::isComplete()})
     */
    public static function draft(string $id, InvoicePrefill $prefill, \DateTimeImmutable $now): self
    {
        if (!$prefill->isComplete()) {
            throw new \LogicException('An incomplete prefill makes no invoice.');
        }
        $today = new \DateTimeImmutable($now->setTimezone(new \DateTimeZone('Europe/Zurich'))->format('Y-m-d'));

        return new self(
            $id,
            $prefill->companyId,
            $prefill->dealId,
            new CustomerDetails($prefill->name, $prefill->street, $prefill->postcode, $prefill->city, $prefill->email),
            $prefill->title,
            $today,
            $today->modify(\sprintf('+%d days', self::DAYS_TO_PAY)),
            [new InvoiceLineInput((string) $prefill->lineText, 1, (int) $prefill->unitPriceRappen)],
        );
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('invoice', $this->id);
    }

    public function auditSummary(): array
    {
        return ['action' => null === $this->loadedAt ? 'created' : 'changed'];
    }
}
