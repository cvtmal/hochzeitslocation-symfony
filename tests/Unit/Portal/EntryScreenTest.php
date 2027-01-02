<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal;

use App\Portal\ValueObject\EntryScreen;
use PHPUnit\Framework\TestCase;

final class EntryScreenTest extends TestCase
{
    public function test_the_order_is_the_one_of_the_flow(): void
    {
        $order = ['art', 'lage', 'adresse', 'gaeste', 'paket', 'trauung', 'ausstattung', 'essen', 'fotos', 'stil', 'text', 'kontakt', 'uebersicht'];

        self::assertSame($order, array_column(EntryScreen::cases(), 'value'));
        self::assertSame(implode('|', $order), EntryScreen::REQUIREMENT);
    }

    public function test_the_draft_answers_the_first_chapter(): void
    {
        $first = array_filter(EntryScreen::cases(), static fn (EntryScreen $screen): bool => 1 === $screen->chapter());

        self::assertSame(implode('|', array_column($first, 'value')), EntryScreen::DRAFT_REQUIREMENT);
    }

    public function test_the_chapters_hold_four_seven_and_two_screens(): void
    {
        $chapters = array_map(static fn (EntryScreen $screen): int => $screen->chapter(), EntryScreen::cases());

        self::assertSame([1, 1, 1, 1, 2, 2, 2, 2, 2, 2, 2, 3, 3], $chapters);
    }

    public function test_the_way_through_the_screens(): void
    {
        self::assertSame(EntryScreen::Setting, EntryScreen::Kind->next());
        self::assertSame(EntryScreen::Address, EntryScreen::Setting->next());
        self::assertSame(EntryScreen::Guests, EntryScreen::Address->next());
        self::assertSame(EntryScreen::Package, EntryScreen::Guests->next());
        self::assertSame(EntryScreen::Ceremony, EntryScreen::Package->next());
        self::assertSame(EntryScreen::Features, EntryScreen::Ceremony->next());
        self::assertSame(EntryScreen::Food, EntryScreen::Features->next());
        self::assertSame(EntryScreen::Photos, EntryScreen::Food->next());
        self::assertSame(EntryScreen::Style, EntryScreen::Photos->next());
        self::assertSame(EntryScreen::Text, EntryScreen::Style->next());
        self::assertSame(EntryScreen::Contact, EntryScreen::Text->next());
        self::assertSame(EntryScreen::Overview, EntryScreen::Contact->next());
        self::assertNull(EntryScreen::Overview->next());

        self::assertNull(EntryScreen::Kind->previous());
        self::assertSame(EntryScreen::Kind, EntryScreen::Setting->previous());
        self::assertSame(EntryScreen::Address, EntryScreen::Guests->previous());
        self::assertSame(EntryScreen::Guests, EntryScreen::Package->previous());
        self::assertSame(EntryScreen::Package, EntryScreen::Ceremony->previous());
        self::assertSame(EntryScreen::Food, EntryScreen::Photos->previous());
        self::assertSame(EntryScreen::Photos, EntryScreen::Style->previous());
        self::assertSame(EntryScreen::Text, EntryScreen::Contact->previous());
        self::assertSame(EntryScreen::Contact, EntryScreen::Overview->previous());
    }

    public function test_a_later_screen_is_after_an_earlier_one(): void
    {
        self::assertTrue(EntryScreen::Ceremony->isAfter(EntryScreen::Package));
        self::assertFalse(EntryScreen::Package->isAfter(EntryScreen::Package));
        self::assertFalse(EntryScreen::Guests->isAfter(EntryScreen::Package));
    }

    public function test_the_edges_of_a_chapter(): void
    {
        self::assertSame(EntryScreen::Kind, EntryScreen::firstOf(1));
        self::assertSame(EntryScreen::Package, EntryScreen::firstOf(2));
        self::assertSame(EntryScreen::Contact, EntryScreen::firstOf(3));

        self::assertNull(EntryScreen::lastBefore(1));
        self::assertSame(EntryScreen::Guests, EntryScreen::lastBefore(2));
        self::assertSame(EntryScreen::Text, EntryScreen::lastBefore(3));
    }

    public function test_the_progress_counts_the_chapter_page_and_every_screen(): void
    {
        $progress = array_map(static fn (EntryScreen $screen): int => $screen->progress(), EntryScreen::cases());

        self::assertSame([20, 40, 60, 80, 13, 25, 38, 50, 63, 75, 88, 33, 67], $progress);
    }
}
