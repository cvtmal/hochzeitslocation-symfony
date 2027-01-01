<?php

declare(strict_types=1);

namespace App\Tests\Unit\Crm;

use App\Crm\ValueObject\PostalAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The addresses of the CRM and of an Eintrag are free text; an invoice needs street, postcode and town apart.
 */
final class PostalAddressTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function readable(): iterable
    {
        yield 'one line' => ['Seestrasse 1, 8000 Zürich', 'Seestrasse 1', '8000', 'Zürich'];
        yield 'several lines, the company first' => ["Seeblick Events AG\nSeestrasse 1\n8000 Zürich", 'Seestrasse 1', '8000', 'Zürich'];
        yield 'a post box below the company' => ["Seeblick Events AG\r\nPostfach\r\n3000 Bern 7", 'Postfach', '3000', 'Bern 7'];
        yield 'the country code' => ['Seestrasse 1, CH-8000 Zürich', 'Seestrasse 1', '8000', 'Zürich'];
        yield 'a German postcode' => ['Hauptstrasse 5, 79098 Freiburg im Breisgau', 'Hauptstrasse 5', '79098', 'Freiburg im Breisgau'];
        yield 'empty parts and stray spaces' => ["  Seestrasse 1 ,\n\n 8000   Zürich \n", 'Seestrasse 1', '8000', 'Zürich'];
    }

    #[DataProvider('readable')]
    public function test_it_reads_street_postcode_and_town(string $text, string $street, string $postcode, string $city): void
    {
        $address = PostalAddress::parse($text);

        self::assertNotNull($address);
        self::assertSame([$street, $postcode, $city], [$address->street, $address->postcode, $address->city]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadable(): iterable
    {
        yield 'nothing' => [''];
        yield 'only separators' => [" ,\n, "];
        yield 'no street' => ['8000 Zürich'];
        yield 'no postcode' => ['Seestrasse 1, Zürich'];
        yield 'no town' => ['Seestrasse 1, 8000'];
        yield 'free text' => ['beim Bahnhof links, dann fragen'];
        yield 'the town is not last' => ['Seestrasse 1, 8000 Zürich, Schweiz'];
        yield 'six digits' => ['Seestrasse 1, 800000 Zürich'];
    }

    #[DataProvider('unreadable')]
    public function test_anything_else_is_no_address(string $text): void
    {
        self::assertNull(PostalAddress::parse($text));
    }

    public function test_one_line_joins_the_parts(): void
    {
        self::assertSame('Seeblick Events AG, beim Bahnhof', PostalAddress::oneLine(" Seeblick Events AG\r\n\r\nbeim Bahnhof, "));
    }
}
