<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

use App\Cms\ReadModel\VenueEdit;
use App\Venues\ValueObject\TermGroup;

/**
 * «Profil zu X % vollständig» on /konto (#86, R-48, P-10): a fixed list of equally weighted items computed from
 * `VenueEdit`. Contact (phone or website) and prices count only when the venue's package shows them. Texts are the
 * default locale's. The percent is rounded down, so 100 means every item is done.
 *
 * Ceremony and amenity are chips of the Hochzeit card (`Cms\ValueObject\FormAreas::FIELDS`, `ceremony:*` and
 * `amenity:*` on `wedding`). Photos link to the Fotos page: an item without a card.
 */
final readonly class ProfileCompleteness
{
    /**
     * At most this many gallery photos are asked for; a package that allows fewer asks for its limit.
     */
    public const int PHOTOS = 5;

    /**
     * @param list<CompletenessItem> $items
     */
    private function __construct(private array $items)
    {
    }

    public static function of(VenueEdit $edit, string $defaultLocale): self
    {
        $package = $edit->header->package;
        $translation = $edit->translation($defaultLocale);
        $items = [
            self::item('summary', LocationCard::Texts, self::filled($translation?->summary)),
            self::item('description', LocationCard::Texts, self::filled($translation?->description)),
            self::item('main_kind', LocationCard::Terms, null !== $edit->mainKind),
            self::item('setting', LocationCard::Terms, self::hasTerms($edit, TermGroup::Setting)),
            self::item('style', LocationCard::Terms, self::hasTerms($edit, TermGroup::Style)),
            self::item('address', LocationCard::Address, self::filled($edit->header->street) && null !== $edit->town),
            self::item('photos', null, $edit->galleryPhotoCount >= min(self::PHOTOS, $package->photoLimit() ?? self::PHOTOS)),
            self::item('inquiry_email', LocationCard::Contact, self::filled($edit->inquiryEmail)),
        ];
        if ($package->showsContact()) {
            $items[] = self::item('phone_or_website', LocationCard::Contact, self::filled($edit->phone) || self::filled($edit->website));
        }
        if ($package->showsPrices()) {
            $items[] = self::item('prices', LocationCard::Prices, null !== $edit->roomRentFromRappen || null !== $edit->menuFromRappen
                || null !== $edit->minimumSpendRappen || null !== $edit->priceLevel);
        }
        $items[] = self::item('ceremony', LocationCard::Wedding, self::hasTerms($edit, TermGroup::Ceremony));
        $items[] = self::item('amenity', LocationCard::Wedding, self::hasTerms($edit, TermGroup::Amenity));
        $items[] = self::item('catering', LocationCard::Wedding, null !== $edit->catering);

        return new self($items);
    }

    /**
     * @return list<CompletenessItem>
     */
    public function items(): array
    {
        return $this->items;
    }

    /**
     * @return list<CompletenessItem>
     */
    public function missing(): array
    {
        return array_values(array_filter($this->items, static fn (CompletenessItem $item): bool => !$item->done));
    }

    public function isComplete(): bool
    {
        return [] === $this->missing();
    }

    public function percent(): int
    {
        $done = \count($this->items) - \count($this->missing());

        return intdiv($done * 100, \count($this->items));
    }

    private static function item(string $code, ?LocationCard $card, bool $done): CompletenessItem
    {
        return new CompletenessItem($code, 'location.completeness.item.'.$code, $card, $done);
    }

    private static function filled(?string $value): bool
    {
        return '' !== trim($value ?? '');
    }

    private static function hasTerms(VenueEdit $edit, TermGroup $group): bool
    {
        return [] !== ($edit->terms[$group->value] ?? []);
    }
}
