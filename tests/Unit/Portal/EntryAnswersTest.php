<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal;

use App\Geo\ValueObject\Canton;
use App\Portal\ValueObject\EntryAnswers;
use App\Venues\ValueObject\VenueKind;
use PHPUnit\Framework\TestCase;

final class EntryAnswersTest extends TestCase
{
    public function test_every_stored_key_is_read(): void
    {
        $answers = EntryAnswers::fromArray([
            'kind' => 'castle',
            'setting' => 'lake',
            'name' => 'Schloss am See',
            'street' => 'Seestrasse 1',
            'town' => '3700 Spiez',
            'canton' => 'be',
            'capacity_min' => 20,
            'capacity_ideal_min' => 60,
            'capacity_ideal_max' => 100,
            'capacity_max' => 150,
            'usage' => 'exclusive',
        ]);

        self::assertEquals(new EntryAnswers(VenueKind::Castle, 'lake', 'Schloss am See', 'Seestrasse 1', '3700 Spiez', Canton::BE, 20, 60, 100, 150, 'exclusive'), $answers);
    }

    public function test_an_empty_draft_answers_nothing(): void
    {
        self::assertEquals(new EntryAnswers(), EntryAnswers::fromArray([]));
    }

    public function test_unknown_keys_and_values_are_ignored(): void
    {
        self::assertEquals(new EntryAnswers(), EntryAnswers::fromArray(['colour' => 'red', 'kind' => 'igloo', 'canton' => 'xx', 'capacity_max' => 'many']));
    }
}
