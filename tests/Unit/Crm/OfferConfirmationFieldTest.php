<?php

declare(strict_types=1);

namespace App\Tests\Unit\Crm;

use App\Crm\ValueObject\OfferConfirmationField;
use PHPUnit\Framework\TestCase;

/**
 * The stored answers are keyed by these values, and no answer is longer than the invoice's column for it.
 */
final class OfferConfirmationFieldTest extends TestCase
{
    public function test_the_fields_are_the_fixed_list(): void
    {
        self::assertSame([
            'invoice_company' => ['text', 200, 'offer.field.invoice_company'],
            'invoice_street' => ['text', 150, 'offer.field.invoice_street'],
            'invoice_postcode' => ['text', 10, 'offer.field.invoice_postcode'],
            'invoice_town' => ['text', 100, 'offer.field.invoice_town'],
            'invoice_email' => ['email', 254, 'offer.field.invoice_email'],
            'remark' => ['textarea', 2000, 'offer.field.remark'],
        ], array_map(
            static fn (OfferConfirmationField $field): array => [$field->inputType(), $field->maxLength(), $field->labelKey()],
            array_column(OfferConfirmationField::cases(), null, 'value'),
        ));
    }
}
