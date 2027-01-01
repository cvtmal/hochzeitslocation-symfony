<?php

declare(strict_types=1);

namespace App\Billing\Form;

use App\Billing\ValueObject\InvoiceLineInput;
use App\Billing\ValueObject\InvoiceTotals;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * One row of an invoice's lines. The VAT rate is no field: a stored line keeps its own, a new one gets today's.
 */
final class InvoiceLineData
{
    public const int TEXT_MAX_LENGTH = 1000;
    public const int QUANTITY_MAX = 999;

    /** CHF 99'999.99, `chk_billing_invoice_lines_unit_price_rappen`. */
    public const int UNIT_PRICE_MAX_RAPPEN = 9_999_999;

    #[Assert\Length(max: self::TEXT_MAX_LENGTH, maxMessage: 'billing.invoice.too_long', normalizer: 'mb_scrub')]
    public ?string $text = null;

    #[Assert\Range(notInRangeMessage: 'billing.invoice.quantity', min: 1, max: self::QUANTITY_MAX)]
    public ?int $quantity = 1;

    /** In Rappen, without VAT. */
    #[Assert\Range(notInRangeMessage: 'billing.invoice.unit_price', min: 0, max: self::UNIT_PRICE_MAX_RAPPEN)]
    public ?int $unitPrice = null;

    public int $vatBasisPoints = InvoiceTotals::VAT_BASIS_POINTS;

    public static function from(InvoiceLineInput $line): self
    {
        $data = new self();
        $data->text = $line->text;
        $data->quantity = $line->quantity;
        $data->unitPrice = $line->unitPriceRappen;
        $data->vatBasisPoints = $line->vatBasisPoints;

        return $data;
    }

    /**
     * The quantity does not count: a free row starts with 1, and emptying text and price is enough to drop a line.
     */
    public function isBlank(): bool
    {
        return '' === ($this->text ?? '') && null === $this->unitPrice;
    }

    public function toInput(): InvoiceLineInput
    {
        return new InvoiceLineInput((string) $this->text, (int) $this->quantity, (int) $this->unitPrice, $this->vatBasisPoints);
    }

    #[Assert\Callback]
    public function refuseHalfFilled(ExecutionContextInterface $context): void
    {
        if ($this->isBlank()) {
            return;
        }
        if ('' === ($this->text ?? '')) {
            $context->buildViolation('billing.invoice.line_text')->atPath('text')->addViolation();
        }
        if (null === $this->quantity) {
            $context->buildViolation('billing.invoice.quantity')->atPath('quantity')->addViolation();
        }
        if (null === $this->unitPrice) {
            $context->buildViolation('billing.invoice.unit_price')->atPath('unitPrice')->addViolation();
        }
    }
}
