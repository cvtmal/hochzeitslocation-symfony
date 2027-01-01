<?php

declare(strict_types=1);

namespace App\Billing\Form;

use App\Billing\Command\SaveInvoice;
use App\Billing\ReadModel\InvoiceRecord;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Billing\ValueObject\InvoicePrefill;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * An invoice as its form holds it. Everything the tables limit is checked here, because the handler checks only the
 * number of lines. The lines are rows with free ones at the end; an emptied row falls away, so no script is needed.
 * The days stay strings (`2027-01-04`), which also compare as days.
 */
final class InvoiceData
{
    private const int BLANK_ROWS = 3;
    private const int DAYS_TO_PAY = 30;

    /** 2020 to 2099: another year is a slip of the keyboard. */
    private const string DAY = '/\A20[2-9]\d-\d{2}-\d{2}\z/';

    /** As `Crm\Form\PropertyConstraints::EMAIL_SHAPE`: an ASCII local part, no separator or control character. */
    private const string EMAIL_SHAPE = '/^[\x21-\x3F\x41-\x7E]+@[^@\p{Z}\p{C}]+\.[^@\p{Z}\p{C}]+$/Du';

    #[Assert\NotBlank(message: 'billing.invoice.required')]
    #[Assert\Length(max: 200, maxMessage: 'billing.invoice.too_long', normalizer: 'mb_scrub')]
    public ?string $customerName = null;

    #[Assert\NotBlank(message: 'billing.invoice.required')]
    #[Assert\Length(max: 150, maxMessage: 'billing.invoice.too_long', normalizer: 'mb_scrub')]
    public ?string $customerStreet = null;

    #[Assert\NotBlank(message: 'billing.invoice.required')]
    #[Assert\Length(max: 10, maxMessage: 'billing.invoice.too_long', normalizer: 'mb_scrub')]
    public ?string $customerPostcode = null;

    #[Assert\NotBlank(message: 'billing.invoice.required')]
    #[Assert\Length(max: 100, maxMessage: 'billing.invoice.too_long', normalizer: 'mb_scrub')]
    public ?string $customerCity = null;

    #[Assert\Sequentially([
        new Assert\Length(max: 254, maxMessage: 'billing.invoice.too_long', normalizer: 'mb_scrub'),
        new Assert\Email(message: 'billing.invoice.email', mode: Assert\Email::VALIDATION_MODE_STRICT, normalizer: 'mb_scrub'),
        new Assert\Regex(pattern: self::EMAIL_SHAPE, message: 'billing.invoice.email', normalizer: 'mb_scrub'),
    ])]
    public ?string $customerEmail = null;

    #[Assert\NotBlank(message: 'billing.invoice.required')]
    #[Assert\Length(max: 80, maxMessage: 'billing.invoice.too_long', normalizer: 'mb_scrub')]
    public ?string $title = null;

    #[Assert\NotBlank(message: 'billing.invoice.day')]
    #[Assert\Regex(pattern: self::DAY, message: 'billing.invoice.day')]
    public ?string $issuedOn = null;

    #[Assert\NotBlank(message: 'billing.invoice.day')]
    #[Assert\Regex(pattern: self::DAY, message: 'billing.invoice.day')]
    public ?string $dueOn = null;

    /** @var array<int, InvoiceLineData> */
    #[Assert\Valid]
    public array $lines = [];

    /**
     * `billing_invoices.updated_at` when the invoice was read; a field only when it is stored already.
     */
    #[Assert\Regex(pattern: '/\A\d{1,12}\z/', message: 'billing.invoice.loaded_at', normalizer: 'mb_scrub')]
    public ?string $loadedAt = null;

    /**
     * @param int $postedRows see {@see self::padded()}
     */
    public static function fromPrefill(InvoicePrefill $prefill, \DateTimeImmutable $now, int $postedRows = 0): self
    {
        $today = $now->setTimezone(new \DateTimeZone('Europe/Zurich'));

        $data = new self();
        $data->customerName = $prefill->name;
        $data->customerStreet = $prefill->street;
        $data->customerPostcode = $prefill->postcode;
        $data->customerCity = $prefill->city;
        $data->customerEmail = $prefill->email;
        $data->title = $prefill->title;
        $data->issuedOn = $today->format('Y-m-d');
        $data->dueOn = $today->modify(\sprintf('+%d days', self::DAYS_TO_PAY))->format('Y-m-d');

        $line = new InvoiceLineData();
        $line->text = $prefill->lineText;
        $line->unitPrice = $prefill->unitPriceRappen;
        $data->lines = self::padded($line->isBlank() ? [] : [$line], $postedRows);

        return $data;
    }

    /**
     * @param int $postedRows see {@see self::padded()}
     */
    public static function fromRecord(InvoiceRecord $invoice, int $postedRows = 0): self
    {
        $data = new self();
        $data->customerName = $invoice->customer->name;
        $data->customerStreet = $invoice->customer->street;
        $data->customerPostcode = $invoice->customer->postcode;
        $data->customerCity = $invoice->customer->city;
        $data->customerEmail = $invoice->customer->email;
        $data->title = $invoice->title;
        $data->issuedOn = $invoice->issuedOn->format('Y-m-d');
        $data->dueOn = $invoice->dueOn->format('Y-m-d');
        $data->lines = self::padded(array_map(InvoiceLineData::from(...), $invoice->lines), $postedRows);
        $data->loadedAt = $invoice->loadedAt;

        return $data;
    }

    /**
     * Whether saving would change nothing.
     */
    public function matches(InvoiceRecord $invoice): bool
    {
        return get_object_vars($this->customer()) === get_object_vars($invoice->customer)
            && $this->title === $invoice->title
            && $this->issuedOn === $invoice->issuedOn->format('Y-m-d')
            && $this->dueOn === $invoice->dueOn->format('Y-m-d')
            && array_map(get_object_vars(...), $this->filledLines()) === array_map(get_object_vars(...), $invoice->lines);
    }

    public function toCreate(string $id, InvoicePrefill $prefill): SaveInvoice
    {
        return $this->toCommand($id, $prefill->companyId, $prefill->dealId, null);
    }

    public function toChange(InvoiceRecord $invoice): SaveInvoice
    {
        return $this->toCommand($invoice->id, $invoice->companyId, $invoice->dealId, (string) $this->loadedAt);
    }

    #[Assert\Callback]
    public function refuseDueBeforeIssued(ExecutionContextInterface $context): void
    {
        if (null !== $this->issuedOn && null !== $this->dueOn && $this->dueOn < $this->issuedOn) {
            $context->buildViolation('billing.invoice.due_before_issued')->atPath('dueOn')->addViolation();
        }
    }

    #[Assert\Callback]
    public function refuseNoLine(ExecutionContextInterface $context): void
    {
        if ([] === $this->filledLines()) {
            $context->buildViolation('billing.invoice.no_line')->atPath('lines')->addViolation();
        }
    }

    private function toCommand(string $id, string $companyId, ?string $dealId, ?string $loadedAt): SaveInvoice
    {
        return new SaveInvoice(
            $id,
            $companyId,
            $dealId,
            $this->customer(),
            (string) $this->title,
            new \DateTimeImmutable((string) $this->issuedOn),
            new \DateTimeImmutable((string) $this->dueOn),
            $this->filledLines(),
            $loadedAt,
        );
    }

    private function customer(): CustomerDetails
    {
        return new CustomerDetails(
            (string) $this->customerName,
            (string) $this->customerStreet,
            (string) $this->customerPostcode,
            (string) $this->customerCity,
            $this->customerEmail,
        );
    }

    /**
     * @return list<InvoiceLineInput>
     */
    private function filledLines(): array
    {
        return array_map(
            static fn (InvoiceLineData $line): InvoiceLineInput => $line->toInput(),
            array_values(array_filter($this->lines, static fn (InvoiceLineData $line): bool => !$line->isBlank())),
        );
    }

    /**
     * @param list<InvoiceLineData> $lines
     * @param int                   $postedRows the rows a submitted form has: somebody else may have removed lines since
     *                                          it was loaded, and what was typed must still find its row
     *
     * @return list<InvoiceLineData>
     */
    private static function padded(array $lines, int $postedRows): array
    {
        $rows = min(InvoiceLineInput::MAX_PER_INVOICE, max(\count($lines) + self::BLANK_ROWS, $postedRows));
        while (\count($lines) < $rows) {
            $lines[] = new InvoiceLineData();
        }

        return $lines;
    }
}
