<?php

declare(strict_types=1);

namespace App\Tests\Unit\Venues;

use App\Venues\ValueObject\Award;
use PHPUnit\Framework\TestCase;

/**
 * The Award enum (#65, S19): its two values in the order of chk_venues_award, and its catalogue key.
 */
final class AwardTest extends TestCase
{
    public function test_two_cases_in_the_order_of_the_check(): void
    {
        self::assertSame(['empfehlung', 'beliebte_location'], array_map(static fn (Award $award): string => $award->value, Award::cases()));
    }

    public function test_an_award_translates_through_the_venues_domain(): void
    {
        $translator = new RecordingTranslator();

        self::assertSame('label', Award::BeliebteLocation->trans($translator, 'de'));
        self::assertSame([['award.beliebte_location', [], 'venues', 'de']], $translator->calls);
    }
}
