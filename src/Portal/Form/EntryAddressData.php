<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\Form\VenueAddressData;
use App\Cms\Form\VenueBasicsData;
use App\Cms\ReadModel\VenueEdit;
use App\Geo\ValueObject\Canton;
use App\Portal\ValueObject\EntryAnswers;
use App\Venues\SlugAllocator;
use App\Venues\ValueObject\TownText;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The screen «Name und Adresse». A draft may leave everything empty (R-78); a location keeps its name and its town.
 * The canton only settles a town two cantons share, so the page shows it when `$askCanton` says so.
 */
final class EntryAddressData implements EntryDraftData
{
    #[Assert\Length(max: 150, maxMessage: 'cms.venue.too_long')]
    public ?string $name = null;

    #[Assert\Length(max: 150, maxMessage: 'cms.venue.too_long')]
    public ?string $street = null;

    #[Assert\Length(max: 100, maxMessage: 'cms.venue.too_long')]
    public ?string $town = null;

    public ?Canton $canton = null;

    public bool $askCanton = false;

    public bool $inVenue = false;

    public static function fromAnswers(EntryAnswers $answers): static
    {
        $data = new self();
        $data->name = $answers->name;
        $data->street = $answers->street;
        $data->town = $answers->town;
        $data->canton = $answers->canton;
        $data->askCanton = null !== $answers->canton;

        return $data;
    }

    public static function fromVenue(VenueEdit $edit): static
    {
        $data = new self();
        $data->inVenue = true;
        $data->name = $edit->header->name;
        $data->street = $edit->header->street;
        $data->town = $edit->town;

        return $data;
    }

    public function answers(): array
    {
        return ['name' => $this->name, 'street' => $this->street, 'town' => $this->town, 'canton' => $this->canton?->value];
    }

    public function cards(VenueEdit $edit): array
    {
        $basics = VenueBasicsData::from($edit);
        $basics->name = $this->name;

        $address = VenueAddressData::from($edit);
        $townChanged = $address->town !== $this->town;
        $moved = $townChanged || $address->street !== $this->street;
        $address->town = $this->town;
        $address->street = $this->street;
        if ($townChanged) {
            $address->canton = $this->canton;
        }
        // Without a street nothing is geocoded, so the pin of the old address would stay.
        $address->useTownCentre = $moved && null === $this->street;

        return [$basics, $address];
    }

    #[Assert\Callback]
    public function validateRules(ExecutionContextInterface $context): void
    {
        if (null !== $this->name && mb_check_encoding($this->name, 'UTF-8') && '' === SlugAllocator::base($this->name)) {
            $context->buildViolation('cms.venue.name.no_slug')->atPath('name')->addViolation();
        }
        if (null !== $this->town && mb_check_encoding($this->town, 'UTF-8') && null === TownText::parse($this->town)) {
            $context->buildViolation('cms.venue.town.format')->atPath('town')->addViolation();
        }
        foreach (['name' => $this->name, 'town' => $this->town] as $path => $value) {
            if ($this->inVenue && null === $value) {
                $context->buildViolation('portal.entry.needed')->atPath($path)->addViolation();
            }
        }
    }
}
