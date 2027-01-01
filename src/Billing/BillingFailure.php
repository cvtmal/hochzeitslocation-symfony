<?php

declare(strict_types=1);

namespace App\Billing;

use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\Exception\CustomerNotChosen;
use App\Billing\Exception\InvalidInvoiceLines;
use App\Billing\Exception\InvoiceHasPayments;
use App\Billing\Exception\InvoiceNotFound;
use App\Billing\Exception\InvoiceNotInState;
use App\Billing\Exception\InvoiceTotalDiffers;
use App\Billing\Exception\StaleInvoice;
use App\Billing\ValueObject\BillingFlash;
use App\Billing\ValueObject\InvoiceLineInput;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * What an admin reads when a command or a call to the billing system fails. The text of an exception is for the
 * console; the one thing shown is what the other system itself said (`BillingRequestRefused::$detail`).
 */
final readonly class BillingFailure
{
    private function __construct()
    {
    }

    /**
     * @param bool $staysDraft true adds to "not set up" that the invoice stays a draft; not true of an issued one
     *
     * @return TranslatableMessage|null null when it is none of ours: throw it again
     */
    public static function message(\Throwable $failure, bool $staysDraft = false): ?TranslatableMessage
    {
        while ($failure instanceof HandlerFailedException && null !== $failure->getPrevious()) {
            $failure = $failure->getPrevious();
        }

        return match (true) {
            $failure instanceof BillingNotConfigured => self::notConfigured($failure, $staysDraft),
            $failure instanceof BillingRequestRefused => null === $failure->detail
                ? self::failure('refused_without_detail')
                : self::failure('refused', ['detail' => $failure->detail]),
            $failure instanceof BillingUnavailable => self::failure('unavailable'),
            $failure instanceof CustomerNotChosen => self::failure('customer_not_chosen'),
            $failure instanceof InvalidInvoiceLines => self::failure('invalid_lines', ['max' => (string) InvoiceLineInput::MAX_PER_INVOICE]),
            $failure instanceof InvoiceHasPayments => self::failure('has_payments'),
            $failure instanceof InvoiceNotFound => self::failure('not_found'),
            $failure instanceof InvoiceNotInState => self::failure('not_in_state'),
            $failure instanceof InvoiceTotalDiffers => self::failure('total_differs'),
            $failure instanceof StaleInvoice => self::failure('stale'),
            default => null,
        };
    }

    /**
     * A refused token or a missing right is no missing setup, and the settings screen already has the sentence for it.
     */
    private static function notConfigured(BillingNotConfigured $failure, bool $staysDraft): TranslatableMessage
    {
        return 'settings.check.missing' === $failure->translationKey
            ? self::failure('not_configured', ['draft' => $staysDraft ? 'yes' : 'no'])
            : BillingFlash::message($failure->translationKey);
    }

    /**
     * @param array<string, string> $parameters
     */
    private static function failure(string $key, array $parameters = []): TranslatableMessage
    {
        return BillingFlash::message('invoice.failure.'.$key, $parameters);
    }
}
