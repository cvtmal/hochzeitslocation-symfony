<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal;

use App\Crm\ValueObject\PostalAddress;
use App\Portal\ValueObject\BillingAddress;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * The portal writes the address and the CRM reads it, and the portal may not use the CRM's class.
 */
final class BillingAddressTest extends TestCase
{
    #[TestWith(['Seestrasse 1', '8706', 'Meilen'])]
    #[TestWith(['Postfach', '3000', 'Bern 7'])]
    #[TestWith(['Hauptstrasse 5', '79098', 'Freiburg im Breisgau'])]
    public function test_the_text_splits_into_the_same_parts_here_and_in_the_crm(string $street, string $postcode, string $town): void
    {
        $address = new BillingAddress($street, $postcode, $town);

        $crm = PostalAddress::parse($address->text());

        self::assertNotNull($crm);
        self::assertSame([$street, $postcode, $town], [$crm->street, $crm->postcode, $crm->city]);
        self::assertEquals($address, BillingAddress::parse($address->text()));
    }

    #[TestWith(["Seeblick Events AG\r\nSeestrasse 1\r\nCH-8706 Meilen"])]
    #[TestWith(['Seestrasse 1, 8706 Meilen, Schweiz'])]
    #[TestWith(['8706 Meilen'])]
    #[TestWith([''])]
    public function test_a_stored_text_reads_as_in_the_crm(string $text): void
    {
        $crm = PostalAddress::parse($text);

        self::assertEquals(null === $crm ? null : new BillingAddress($crm->street, $crm->postcode, $crm->city), BillingAddress::parse($text));
    }
}
