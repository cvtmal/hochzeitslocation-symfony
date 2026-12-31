<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\ReadModel\VenueChoiceQuery;
use App\Factory\VenueFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\Entity\Town;
use App\Shared\Translation\EnabledLocale;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

use function Zenstruck\Foundry\Persistence\repository;

final class VenueChoiceQueryTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    public function test_the_label_wins_over_the_name_in_any_case(): void
    {
        [$here, $there] = $this->towns();
        $first = $this->venue('Überblick am See', $here);
        $this->venue('Überblick am See', $there);

        self::assertSame($first->id(), $this->venues()->idOf("Überblick am See, {$here->name()}", null));
        self::assertSame($first->id(), $this->venues()->idOf(mb_strtoupper("  Überblick am See, {$here->name()} "), null));
        self::assertNull($this->venues()->idOf('Überblick am See', null), 'Two venues have this name.');
    }

    public function test_a_name_is_enough_when_only_one_venue_has_it(): void
    {
        $venue = $this->venue('Einmaliges Haus', $this->towns()[0]);

        self::assertSame($venue->id(), $this->venues()->idOf('einmaliges haus', null));
    }

    public function test_two_venues_with_one_label_give_no_id_and_one_choice(): void
    {
        [$here] = $this->towns();
        $this->venue('Doppeltes Haus', $here);
        $this->venue('Doppeltes Haus', $here);
        $label = "Doppeltes Haus, {$here->name()}";

        self::assertNull($this->venues()->idOf($label, null));
        self::assertCount(1, array_keys($this->venues()->labels(null), $label, true));
    }

    public function test_an_unknown_or_unreadable_text_gives_no_id(): void
    {
        foreach (['', 'Gibt es nicht', "Haus\0", "Haus \xC3\x28"] as $text) {
            self::assertNull($this->venues()->idOf($text, null));
        }
    }

    public function test_an_unpublished_venue_is_a_choice_only_for_its_own_invitation(): void
    {
        $venue = $this->venue('Geheimes Haus', $this->towns()[0], VenueStatus::Unpublished);
        $label = "Geheimes Haus, {$venue->town()?->name()}";

        self::assertNull($this->venues()->idOf($label, null));
        self::assertNotContains($label, $this->venues()->labels(null));
        self::assertSame($venue->id(), $this->venues()->idOf($label, $venue->id()));
        self::assertContains($label, $this->venues()->labels($venue->id()));
    }

    public function test_the_choices_are_sorted_by_name(): void
    {
        [$here] = $this->towns();
        $this->venue('Zzz Haus', $here);
        $this->venue('Aaa Haus', $here);
        $homeless = VenueFactory::new()->withoutLocation()->create(['name' => 'Mmm Haus']);
        VenueTranslationFactory::createOne(['venue' => $homeless]);

        $own = array_values(array_filter($this->venues()->labels(null), static fn (string $label): bool => 1 === preg_match('/^(Aaa|Mmm|Zzz) Haus/', $label)));

        self::assertSame(["Aaa Haus, {$here->name()}", 'Mmm Haus', "Zzz Haus, {$here->name()}"], $own);
    }

    private function venue(string $name, Town $town, VenueStatus $status = VenueStatus::Published): Venue
    {
        $venue = VenueFactory::createOne(['name' => $name, 'town' => $town, 'status' => $status]);
        VenueTranslationFactory::createOne(['venue' => $venue]);

        return $venue;
    }

    /**
     * @return array{Town, Town} with different names
     */
    private function towns(): array
    {
        $here = repository(Town::class)->findOneBy(['name' => 'Meilen']);
        $there = repository(Town::class)->findOneBy(['name' => 'Luzern']);
        self::assertInstanceOf(Town::class, $here);
        self::assertInstanceOf(Town::class, $there);

        return [$here, $there];
    }

    private function venues(): VenueChoiceQuery
    {
        return new VenueChoiceQuery($this->connection, new EnabledLocale(['de'], 'de'));
    }
}
