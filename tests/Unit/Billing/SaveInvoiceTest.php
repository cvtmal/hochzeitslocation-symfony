<?php

declare(strict_types=1);

namespace App\Tests\Unit\Billing;

use App\Billing\Command\SaveInvoice;
use App\Billing\Form\InvoiceData;
use App\Billing\ValueObject\InvoicePrefill;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SaveInvoiceTest extends TestCase
{
    public function test_a_draft_is_what_the_untouched_form_saves(): void
    {
        $prefill = self::prefill();
        // Already the next day in Zurich.
        $now = new \DateTimeImmutable('2027-01-31 23:30:00 UTC');

        $draft = SaveInvoice::draft('id', $prefill, $now);

        self::assertEquals(InvoiceData::fromPrefill($prefill, $now)->toCreate('id', $prefill), $draft);
        self::assertSame(['2027-02-01', '2027-03-03'], [$draft->issuedOn->format('Y-m-d'), $draft->dueOn->format('Y-m-d')]);
        self::assertCount(1, $draft->lines);
    }

    #[DataProvider('gaps')]
    public function test_a_prefill_with_a_gap_makes_no_draft(InvoicePrefill $prefill): void
    {
        self::assertFalse($prefill->isComplete());

        $this->expectException(\LogicException::class);
        SaveInvoice::draft('id', $prefill, new \DateTimeImmutable());
    }

    /**
     * @return iterable<string, array{InvoicePrefill}>
     */
    public static function gaps(): iterable
    {
        yield 'no name' => [self::prefill(name: '')];
        yield 'no street' => [self::prefill(street: '')];
        yield 'blank street' => [self::prefill(street: ' ')];
        yield 'no postcode' => [self::prefill(postcode: '')];
        yield 'postcode of 11 characters' => [self::prefill(postcode: 'CH-8001 Zür')];
        yield 'no city' => [self::prefill(city: '')];
        yield 'no title' => [self::prefill(title: '')];
        yield 'no line' => [self::prefill(lineText: null)];
        yield 'no price' => [self::prefill(price: null)];
    }

    public function test_the_email_address_may_be_missing_and_the_price_may_be_zero(): void
    {
        self::assertTrue(self::prefill(postcode: '1234567890', email: null, price: 0)->isComplete());
    }

    private static function prefill(
        string $name = 'Seeblick AG',
        string $street = 'Seestrasse 1',
        string $postcode = '8001',
        string $city = 'Zürich',
        ?string $email = 'rechnung@seeblick.example',
        string $title = 'Paket Premium',
        ?string $lineText = 'Paket Premium, erstes Jahr',
        ?int $price = 32500,
    ): InvoicePrefill {
        return new InvoicePrefill('company', 'deal', $name, $street, $postcode, $city, $email, $title, $lineText, $price);
    }
}
