<?php

declare(strict_types=1);

namespace App\Billing\Form;

use App\Billing\Command\SendInvoice;
use Symfony\Component\Validator\Constraints as Assert;

final class SendInvoiceData
{
    public const int SUBJECT_MAX = 150;
    public const int TEXT_MAX = 5000;

    // 254 is the width of billing_invoices.sent_to. Written after the mail is out, it must fit.
    #[Assert\NotBlank(message: 'billing.send.to')]
    #[Assert\Length(max: 254, maxMessage: 'billing.send.too_long')]
    #[Assert\Email(message: 'billing.send.to', mode: Assert\Email::VALIDATION_MODE_STRICT, normalizer: 'mb_scrub')]
    public ?string $to = null;

    #[Assert\NotBlank(message: 'billing.send.subject')]
    #[Assert\Length(max: self::SUBJECT_MAX, maxMessage: 'billing.send.too_long')]
    #[Assert\Regex('/\A[^\r\n]*\z/D', message: 'billing.send.subject_line', normalizer: 'mb_scrub')]
    public ?string $subject = null;

    #[Assert\NotBlank(message: 'billing.send.text')]
    #[Assert\Length(max: self::TEXT_MAX, maxMessage: 'billing.send.too_long')]
    public ?string $text = null;

    public function toCommand(string $invoiceId): SendInvoice
    {
        return new SendInvoice($invoiceId, (string) $this->to, (string) $this->subject, (string) $this->text);
    }
}
