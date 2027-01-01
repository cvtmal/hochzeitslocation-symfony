<?php

declare(strict_types=1);

namespace App\Billing\Entity;

use App\Billing\Repository\BillingInvoiceLineRepository;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Shared\Uid\EntityId;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A line at position 1…20. No mutator: the repository replaces the lines of an invoice as a whole.
 */
#[ORM\Entity(repositoryClass: BillingInvoiceLineRepository::class)]
#[ORM\Table(name: 'billing_invoice_lines')]
#[ORM\Index(name: 'idx_billing_invoice_lines_invoice_id', columns: ['invoice_id'])]
#[ORM\UniqueConstraint(name: 'uk_billing_invoice_lines_invoice_id_position', columns: ['invoice_id', 'position'])]
class BillingInvoiceLine
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: BillingInvoice::class)]
    #[ORM\JoinColumn(name: 'invoice_id', nullable: false, onDelete: 'CASCADE')]
    private BillingInvoice $invoice;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position;

    #[ORM\Column(type: Types::STRING, length: 1000)]
    private string $text;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $quantity;

    #[ORM\Column(type: Types::BIGINT)]
    private int $unitPriceRappen;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $vatBasisPoints;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(BillingInvoice $invoice, int $position, InvoiceLineInput $line)
    {
        $this->id = EntityId::generate();
        $this->invoice = $invoice;
        $this->position = $position;
        $this->text = $line->text;
        $this->quantity = $line->quantity;
        $this->unitPriceRappen = $line->unitPriceRappen;
        $this->vatBasisPoints = $line->vatBasisPoints;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function id(): string
    {
        \assert(null !== $this->id);

        return $this->id;
    }

    public function invoice(): BillingInvoice
    {
        return $this->invoice;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function input(): InvoiceLineInput
    {
        return new InvoiceLineInput($this->text, $this->quantity, $this->unitPriceRappen, $this->vatBasisPoints);
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
