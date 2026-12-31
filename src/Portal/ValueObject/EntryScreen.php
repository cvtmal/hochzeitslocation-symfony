<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

/**
 * The screens of the entry flow (R-73, S29) in the order a manager meets them, the case's value being the URL segment
 * and what `current_screen` stores. The three chapters are 4, 6 and 3 screens long. `BUILT` names the screens that
 * exist: the flow skips the others, and the old wizard takes over after the last one.
 */
enum EntryScreen: string
{
    case Kind = 'art';
    case Setting = 'lage';
    case Address = 'adresse';
    case Guests = 'gaeste';
    case Ceremony = 'trauung';
    case Features = 'ausstattung';
    case Food = 'essen';
    case Photos = 'fotos';
    case Style = 'stil';
    case Text = 'text';
    case Contact = 'kontakt';
    case Package = 'paket';
    case Overview = 'uebersicht';

    public const string REQUIREMENT = 'art|lage|adresse|gaeste|trauung|ausstattung|essen|fotos|stil|text|kontakt|paket|uebersicht';

    /** Chapter 1: the screens a draft answers, before the location exists. */
    public const string DRAFT_REQUIREMENT = 'art|lage|adresse|gaeste';

    private const array BUILT = [
        self::Kind,
        self::Setting,
        self::Address,
        self::Guests,
        self::Ceremony,
        self::Features,
        self::Food,
        self::Photos,
        self::Style,
        self::Text,
        self::Contact,
        self::Package,
        self::Overview,
    ];

    public static function firstBuiltOf(int $chapter): ?self
    {
        return self::firstBuilt(array_values(array_filter(self::cases(), static fn (self $screen): bool => $screen->chapter() === $chapter)));
    }

    public static function lastBuiltBefore(int $chapter): ?self
    {
        return self::firstBuilt(array_reverse(array_values(array_filter(self::cases(), static fn (self $screen): bool => $screen->chapter() < $chapter))));
    }

    public function isBuilt(): bool
    {
        return \in_array($this, self::BUILT, true);
    }

    public function chapter(): int
    {
        return match ($this) {
            self::Kind, self::Setting, self::Address, self::Guests => 1,
            self::Ceremony, self::Features, self::Food, self::Photos, self::Style, self::Text => 2,
            self::Contact, self::Package, self::Overview => 3,
        };
    }

    public function next(): ?self
    {
        return self::firstBuilt(\array_slice(self::cases(), $this->index() + 1));
    }

    public function previous(): ?self
    {
        return self::firstBuilt(array_reverse(\array_slice(self::cases(), 0, $this->index())));
    }

    /**
     * How far into its chapter the screen stands, in percent. The chapter's own page counts as its first state (0 %),
     * and screens that are not built yet count too, so a bar does not jump back when one is added.
     */
    public function progress(): int
    {
        $chapter = array_values(array_filter(self::cases(), fn (self $screen): bool => $screen->chapter() === $this->chapter()));

        return (int) round(100 * ((int) array_search($this, $chapter, true) + 1) / (\count($chapter) + 1));
    }

    /**
     * @param list<self> $screens
     */
    private static function firstBuilt(array $screens): ?self
    {
        foreach ($screens as $screen) {
            if ($screen->isBuilt()) {
                return $screen;
            }
        }

        return null;
    }

    private function index(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
