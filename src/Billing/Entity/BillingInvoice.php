<?php

declare(strict_types=1);

namespace App\Billing\Entity;

use App\Billing\Exception\InvoiceNotInState;
use App\Billing\Repository\BillingInvoiceRepository;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\Invoice;
use App\Billing\ValueObject\InvoiceState;
use App\Billing\ValueObject\InvoiceStatus;
use App\Billing\ValueObject\InvoiceTotals;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Our own record of an invoice (S35). It is the truth until the invoice is issued; from then on state and amounts are
 * what the billing system answers, and only net and VAT stay ours. Every method refuses a state it does not belong to.
 *
 * The ids of Location and deal are the CRM's, without a foreign key. The invoice keeps the name and address it was
 * written with.
 */
#[ORM\Entity(repositoryClass: BillingInvoiceRepository::class)]
#[ORM\Table(name: 'billing_invoices')]
#[ORM\Index(name: 'idx_billing_invoices_state_issued_on', columns: ['state', 'issued_on'])]
#[ORM\Index(name: 'idx_billing_invoices_deal_id', columns: ['deal_id'])]
#[ORM\UniqueConstraint(name: 'uk_billing_invoices_reference', columns: ['reference'])]
class BillingInvoice
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $id;

    #[ORM\Column(type: Types::GUID)]
    private string $companyId;

    #[ORM\Column(type: Types::GUID, nullable: true)]
    private ?string $dealId;

    #[ORM\Column(type: Types::STRING, length: 200)]
    private string $customerName;

    #[ORM\Column(type: Types::STRING, length: 150)]
    private string $customerStreet;

    #[ORM\Column(type: Types::STRING, length: 10)]
    private string $customerPostcode;

    #[ORM\Column(type: Types::STRING, length: 100)]
    private string $customerCity;

    #[ORM\Column(type: Types::STRING, length: 254, nullable: true)]
    private ?string $customerEmail;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $title;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $issuedOn;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dueOn;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: InvoiceStatus::class)]
    private InvoiceStatus $state = InvoiceStatus::Draft;

    #[ORM\Column(type: Types::BIGINT)]
    private int $netRappen;

    #[ORM\Column(type: Types::BIGINT)]
    private int $vatRappen;

    #[ORM\Column(type: Types::BIGINT)]
    private int $totalRappen;

    #[ORM\Column(type: Types::BIGINT, options: ['default' => 0])]
    private int $paidRappen = 0;

    #[ORM\Column(type: Types::BIGINT, options: ['default' => 0])]
    private int $openRappen = 0;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastPaidOn = null;

    #[ORM\Column(type: Types::STRING, length: 64, nullable: true)]
    private ?string $reference = null;

    #[ORM\Column(type: Types::STRING, length: 50, nullable: true)]
    private ?string $number = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $sentAt = null;

    #[ORM\Column(type: Types::STRING, length: 254, nullable: true)]
    private ?string $sentTo = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $refreshedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        string $id,
        string $companyId,
        ?string $dealId,
        CustomerDetails $customer,
        string $title,
        \DateTimeImmutable $issuedOn,
        \DateTimeImmutable $dueOn,
        InvoiceTotals $totals,
        \DateTimeImmutable $now,
    ) {
        $this->id = $id;
        $this->companyId = $companyId;
        $this->dealId = $dealId;
        $this->createdAt = $now;
        $this->rewrite($customer, $title, $issuedOn, $dueOn, $totals, $now);
    }

    public function rewrite(
        CustomerDetails $customer,
        string $title,
        \DateTimeImmutable $issuedOn,
        \DateTimeImmutable $dueOn,
        InvoiceTotals $totals,
        \DateTimeImmutable $now,
    ): void {
        $this->allow($this->state->isEditable());

        $this->customerName = $customer->name;
        $this->customerStreet = $customer->street;
        $this->customerPostcode = $customer->postcode;
        $this->customerCity = $customer->city;
        $this->customerEmail = $customer->email;
        $this->title = $title;
        $this->issuedOn = $issuedOn;
        $this->dueOn = $dueOn;
        $this->netRappen = $totals->netRappen;
        $this->vatRappen = $totals->vatRappen;
        $this->totalRappen = $totals->totalRappen;
        $this->updatedAt = $now;
    }

    /**
     * From here on the outcome is unknown until issued() or backToDraft(), so the invoice cannot be edited.
     */
    public function beginTransfer(\DateTimeImmutable $now): void
    {
        $this->allow($this->state->isTransferable());

        $this->state = InvoiceStatus::Transferring;
        $this->updatedAt = $now;
    }

    public function backToDraft(\DateTimeImmutable $now): void
    {
        $this->allow(InvoiceStatus::Transferring === $this->state);

        $this->state = InvoiceStatus::Draft;
        $this->updatedAt = $now;
    }

    public function issued(Invoice $answer, ?\DateTimeImmutable $lastPaidOn, \DateTimeImmutable $now): void
    {
        $this->allow(InvoiceStatus::Transferring === $this->state);

        $this->reference = $answer->reference;
        $this->number = $answer->number;
        $this->takeOver($answer, $lastPaidOn, $now);
    }

    public function sent(string $to, \DateTimeImmutable $now): void
    {
        $this->allow($this->state->isSendable());

        $this->sentTo = $to;
        $this->sentAt = $now;
        $this->updatedAt = $now;
    }

    public function refreshed(Invoice $answer, ?\DateTimeImmutable $lastPaidOn, \DateTimeImmutable $now): void
    {
        $this->allow($this->state->isIssued());

        $this->takeOver($answer, $lastPaidOn, $now);
    }

    /**
     * @throws InvoiceNotInState
     */
    public function assertEditable(): void
    {
        $this->allow($this->state->isEditable());
    }

    /**
     * @throws InvoiceNotInState
     */
    public function assertTransferable(): void
    {
        $this->allow($this->state->isTransferable());
    }

    /**
     * @throws InvoiceNotInState
     */
    public function assertSendable(): void
    {
        $this->allow($this->state->isSendable());
    }

    public function id(): string
    {
        return $this->id;
    }

    public function customer(): CustomerDetails
    {
        return new CustomerDetails($this->customerName, $this->customerStreet, $this->customerPostcode, $this->customerCity, $this->customerEmail);
    }

    public function totals(): InvoiceTotals
    {
        return new InvoiceTotals($this->netRappen, $this->vatRappen, $this->totalRappen);
    }

    public function companyId(): string
    {
        return $this->companyId;
    }

    public function dealId(): ?string
    {
        return $this->dealId;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function issuedOn(): \DateTimeImmutable
    {
        return $this->issuedOn;
    }

    public function dueOn(): \DateTimeImmutable
    {
        return $this->dueOn;
    }

    public function state(): InvoiceStatus
    {
        return $this->state;
    }

    public function paidRappen(): int
    {
        return $this->paidRappen;
    }

    public function openRappen(): int
    {
        return $this->openRappen;
    }

    public function lastPaidOn(): ?\DateTimeImmutable
    {
        return $this->lastPaidOn;
    }

    public function reference(): ?string
    {
        return $this->reference;
    }

    /**
     * @throws InvoiceNotInState before the invoice is issued
     */
    public function issuedReference(): string
    {
        return $this->reference ?? throw InvoiceNotInState::is($this->state);
    }

    public function number(): ?string
    {
        return $this->number;
    }

    public function sentAt(): ?\DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function sentTo(): ?string
    {
        return $this->sentTo;
    }

    public function refreshedAt(): ?\DateTimeImmutable
    {
        return $this->refreshedAt;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function takeOver(Invoice $answer, ?\DateTimeImmutable $lastPaidOn, \DateTimeImmutable $now): void
    {
        $this->state = InvoiceStatus::fromSystem($answer->state);
        $this->refreshedAt = $now;
        $this->updatedAt = $now;

        // Which amounts a cancelled invoice has over there is unknown, so ours stay.
        if (InvoiceState::Cancelled === $answer->state) {
            return;
        }

        $this->totalRappen = $answer->totalRappen;
        $this->paidRappen = $answer->paidRappen;
        $this->openRappen = $answer->openRappen;
        $this->lastPaidOn = $lastPaidOn;
    }

    private function allow(bool $allowed): void
    {
        if (!$allowed) {
            throw InvoiceNotInState::is($this->state);
        }
    }
}
