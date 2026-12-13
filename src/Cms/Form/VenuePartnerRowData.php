<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEditPartner;
use App\Venues\ValueObject\PartnerCategory;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * One row of the Partner-Dienstleister card (#70). A row with every field empty is no partner; a filled row needs
 * category and name (plan P3); a row marked `remove` is dropped unchecked. The website follows `VenueContactData`'s.
 */
final class VenuePartnerRowData
{
    #[Assert\Range(notInRangeMessage: 'cms.venue.position.range', min: 1, max: 99)]
    public ?int $position = null;

    public ?PartnerCategory $category = null;

    #[Assert\Length(max: 120, maxMessage: 'cms.venue.too_long')]
    public ?string $name = null;

    #[Assert\Length(max: 500, maxMessage: 'cms.venue.too_long')]
    #[Assert\Regex(pattern: '/\Ahttps?:\/\//', message: 'cms.venue.website.scheme', normalizer: 'mb_scrub')]
    public ?string $website = null;

    public bool $remove = false;

    public static function from(VenueEditPartner $partner, int $position): self
    {
        $row = new self();
        $row->position = $position;
        $row->category = $partner->category;
        $row->name = $partner->name;
        $row->website = $partner->website;

        return $row;
    }

    public static function blank(int $position): self
    {
        $row = new self();
        $row->position = $position;

        return $row;
    }

    public function isBlank(): bool
    {
        return null === $this->category && null === self::text($this->name) && null === self::text($this->website);
    }

    /**
     * Whether the row becomes a partner: neither removed nor blank.
     */
    public function isKept(): bool
    {
        return !$this->remove && !$this->isBlank();
    }

    #[Assert\Callback]
    public function validateComplete(ExecutionContextInterface $context): void
    {
        if (!$this->isKept()) {
            return;
        }
        if (null === $this->category) {
            $context->buildViolation('cms.venue.partner.category_required')->atPath('category')->addViolation();
        }
        if (null === self::text($this->name)) {
            $context->buildViolation('cms.venue.partner.name_required')->atPath('name')->addViolation();
        }
    }

    /**
     * @return array{category: string, name: string, website: ?string}
     */
    public function toArray(): array
    {
        $invalid = static fn (): never => throw new \LogicException('Validate the form before building its command.');

        return [
            'category' => ($this->category ?? $invalid())->value,
            'name' => self::text($this->name) ?? $invalid(),
            'website' => self::text($this->website),
        ];
    }

    private static function text(?string $value): ?string
    {
        $value = null === $value ? '' : trim($value);

        return '' === $value ? null : $value;
    }
}
