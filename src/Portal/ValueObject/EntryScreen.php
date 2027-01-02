<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

/**
 * The screens of the entry flow (R-73, S29) in the order a manager meets them, the case's value being the URL segment
 * and what `current_screen` stores. The three chapters are 4, 7 and 2 screens long. Paket comes early, so that we know what a
 * manager wants who stops later on (#131).
 */
enum EntryScreen: string
{
    case Kind = 'art';
    case Setting = 'lage';
    case Address = 'adresse';
    case Guests = 'gaeste';
    case Package = 'paket';
    case Ceremony = 'trauung';
    case Features = 'ausstattung';
    case Food = 'essen';
    case Photos = 'fotos';
    case Style = 'stil';
    case Text = 'text';
    case Contact = 'kontakt';
    case Overview = 'uebersicht';

    public const string REQUIREMENT = 'art|lage|adresse|gaeste|paket|trauung|ausstattung|essen|fotos|stil|text|kontakt|uebersicht';

    /** Chapter 1: the screens a draft answers, before the location exists. */
    public const string DRAFT_REQUIREMENT = 'art|lage|adresse|gaeste';

    public static function firstOf(int $chapter): self
    {
        return array_find(self::cases(), static fn (self $screen): bool => $screen->chapter() === $chapter)
            ?? throw new \LogicException(\sprintf('There is no chapter %d.', $chapter));
    }

    public static function lastBefore(int $chapter): ?self
    {
        return array_find(array_reverse(self::cases()), static fn (self $screen): bool => $screen->chapter() < $chapter);
    }

    public function chapter(): int
    {
        return match ($this) {
            self::Kind, self::Setting, self::Address, self::Guests => 1,
            self::Package, self::Ceremony, self::Features, self::Food, self::Photos, self::Style, self::Text => 2,
            self::Contact, self::Overview => 3,
        };
    }

    public function next(): ?self
    {
        return self::cases()[$this->index() + 1] ?? null;
    }

    public function previous(): ?self
    {
        return self::cases()[$this->index() - 1] ?? null;
    }

    public function isAfter(self $other): bool
    {
        return $this->index() > $other->index();
    }

    /**
     * How far into its chapter the screen stands, in percent. The chapter's own page counts as its first state (0 %).
     */
    public function progress(): int
    {
        $chapter = array_values(array_filter(self::cases(), fn (self $screen): bool => $screen->chapter() === $this->chapter()));

        return (int) round(100 * ((int) array_search($this, $chapter, true) + 1) / (\count($chapter) + 1));
    }

    private function index(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
