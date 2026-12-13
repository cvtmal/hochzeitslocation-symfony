<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\RegionEdit;
use App\Cms\ReadModel\RegionTown;
use App\Geo\ValueObject\RegionRule;
use App\Geo\ValueObject\RegionRulePart;
use App\Geo\ValueObject\RegionType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The region editor (#76): the region's fields and its rule (P7). Cantons are chips;
 * municipalities are the stored BFS numbers as ticked chips plus three town rows; circles are
 * the stored ones (radius, "entfernen") plus two town rows with a radius. A rule never holds a
 * town id (#60, D1): `rule()` turns the picked towns into their BFS number or a circle centre.
 * The limits equal SaveRegionHandler's and RegionRule's, so a bad value is a 422 on its field.
 */
final class RegionData
{
    public const int MAX_SLUG_LENGTH = 64;
    public const int MAX_NAME_LENGTH = 100;
    public const int MAX_MAIN_KEYWORD_LENGTH = 150;
    public const int MAX_KM = RegionRule::MAX_KM;
    public const int ADD_TOWN_ROWS = 3;
    public const int NEW_CIRCLE_ROWS = 2;
    /** chk_regions_slug: lower-case words joined by single hyphens. */
    public const string SLUG_PATTERN = '/\A[a-z0-9]+(-[a-z0-9]+)*\z/';

    #[Assert\NotBlank(message: 'cms.region.name.required')]
    #[Assert\Length(max: self::MAX_NAME_LENGTH, maxMessage: 'cms.region.too_long')]
    public ?string $name = null;

    #[Assert\NotBlank(message: 'cms.region.slug.required')]
    #[Assert\Length(max: self::MAX_SLUG_LENGTH, maxMessage: 'cms.region.too_long')]
    #[Assert\Regex(pattern: self::SLUG_PATTERN, message: 'cms.region.slug.format', normalizer: 'mb_scrub')]
    public ?string $slug = null;

    #[Assert\NotNull(message: 'cms.region.type.required')]
    public ?RegionType $type = RegionType::Area;

    public ?string $parentId = null;

    #[Assert\NotBlank(message: 'cms.region.main_keyword.required')]
    #[Assert\Length(max: self::MAX_MAIN_KEYWORD_LENGTH, maxMessage: 'cms.region.too_long')]
    public ?string $mainKeyword = null;

    public bool $isLake = false;

    public bool $stated = false;

    /** @var list<string> canton codes */
    public array $cantons = [];

    /** @var list<int> BFS numbers; the choices are the numbers stored */
    public array $municipalities = [];

    /** A town id from the town combobox, whose BFS number joins the list. */
    public ?string $addTown1 = null;

    public ?string $addTown2 = null;

    public ?string $addTown3 = null;

    /** @var array<int, RegionCircleData> keyed from 1, the form's child names */
    #[Assert\Valid]
    public array $circleRows = [];

    /** @var array<int, RegionNewCircleData> keyed 1 to 2, the form's child names */
    #[Assert\Valid]
    public array $newCircleRows = [];

    /**
     * A new region: an area without parent and an empty rule.
     */
    public static function blank(): self
    {
        return self::withNewCircleRows(new self());
    }

    public static function fromEdit(RegionEdit $region): self
    {
        $data = new self();
        $data->name = $region->name;
        $data->slug = $region->slug;
        $data->type = $region->type;
        $data->parentId = $region->parentId;
        $data->mainKeyword = $region->mainKeyword;
        $data->isLake = $region->isLake;
        $data->stated = $region->stated;
        $data->cantons = $region->rule->cantons;
        $data->municipalities = $region->rule->municipalities;
        foreach ($region->rule->circles as $index => $circle) {
            $data->circleRows[$index + 1] = RegionCircleData::of($circle);
        }

        return self::withNewCircleRows($data);
    }

    /**
     * Every town id picked in a town row, for one lookup.
     *
     * @return list<string>
     */
    public function pickedTownIds(): array
    {
        $ids = [];
        foreach ($this->townFields() as $id) {
            if (!self::isBlank($id)) {
                $ids[] = (string) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * The town rows whose id names no town, as form paths: `['addTown2']` or
     * `['newCircleRows', '1', 'town']`.
     *
     * @param array<string, RegionTown> $towns the picked towns, keyed by id
     *
     * @return list<list<string>>
     */
    public function unresolvedTowns(array $towns): array
    {
        $paths = [];
        foreach ($this->townFields() as $path => $id) {
            if (!self::isBlank($id) && !isset($towns[(string) $id])) {
                $paths[] = explode('.', $path);
            }
        }

        return $paths;
    }

    /**
     * The rule as RegionRule::fromArray() takes it: municipalities as ints, the stored circles
     * that stay, and a circle around each picked town of a new circle row.
     *
     * @param array<string, RegionTown> $towns the picked towns, keyed by id
     *
     * @return array{cantons: list<string>, municipalities: list<int>, circles: list<array{label: string, lat: float, lng: float, km: int|float}>}
     */
    public function rule(array $towns): array
    {
        $municipalities = array_map(intval(...), $this->municipalities);
        foreach ([$this->addTown1, $this->addTown2, $this->addTown3] as $id) {
            if (!self::isBlank($id) && isset($towns[(string) $id])) {
                $municipalities[] = $towns[(string) $id]->bfsNumber;
            }
        }

        $circles = [];
        foreach ($this->circleRows as $row) {
            if (!$row->remove && null !== $row->km) {
                $circles[] = ['label' => $row->label, 'lat' => $row->lat, 'lng' => $row->lng, 'km' => self::km($row->km)];
            }
        }
        foreach ($this->newCircleRows as $row) {
            $town = self::isBlank($row->town) ? null : ($towns[(string) $row->town] ?? null);
            if (null !== $town && null !== $row->km) {
                $circles[] = ['label' => $town->name, 'lat' => $town->lat, 'lng' => $town->lng, 'km' => self::km($row->km)];
            }
        }

        return [
            RegionRulePart::CantonList->value => $this->cantons,
            RegionRulePart::TownList->value => array_values(array_unique($municipalities)),
            RegionRulePart::Circle->value => $circles,
        ];
    }

    public static function isBlank(?string $value): bool
    {
        return null === $value || '' === trim($value);
    }

    /**
     * The town fields by form path, dot-separated.
     *
     * @return array<string, ?string>
     */
    private function townFields(): array
    {
        $fields = ['addTown1' => $this->addTown1, 'addTown2' => $this->addTown2, 'addTown3' => $this->addTown3];
        foreach ($this->newCircleRows as $key => $row) {
            $fields['newCircleRows.'.$key.'.town'] = $row->town;
        }

        return $fields;
    }

    /** A whole radius is stored as an int, as the seed has it. */
    private static function km(float $km): int|float
    {
        return floor($km) === $km ? (int) $km : $km;
    }

    private static function withNewCircleRows(self $data): self
    {
        for ($i = 1; $i <= self::NEW_CIRCLE_ROWS; ++$i) {
            $data->newCircleRows[$i] = new RegionNewCircleData();
        }

        return $data;
    }
}
