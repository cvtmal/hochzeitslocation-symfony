<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

/**
 * One entry of the home search's "Wo?" field (#72): a region (or lake) with its landing page,
 * or a town with its lowest ZIP. `value` is what the form submits as `ort`
 * (`region:<slug>` or `town:<id>`), and what `WhereSuggestionQuery::byValue()` reads back.
 */
final readonly class WhereSuggestion
{
    public const string REGION = 'region';
    public const string LAKE = 'lake';
    public const string TOWN = 'town';

    private function __construct(
        public string $type,
        public string $label,
        public string $value,
        public ?string $pageSlug,
        public ?string $regionSlug,
        public ?string $townId,
    ) {
    }

    public static function region(string $regionSlug, string $pageSlug, string $name, bool $isLake): self
    {
        return new self($isLake ? self::LAKE : self::REGION, $name, 'region:'.$regionSlug, $pageSlug, $regionSlug, null);
    }

    public static function town(string $id, string $name, string $zip): self
    {
        return new self(self::TOWN, $zip.' '.$name, 'town:'.$id, null, null, $id);
    }

    public function isRegion(): bool
    {
        return self::TOWN !== $this->type;
    }
}
