<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

use App\Cms\ReadModel\VenueEdit;
use App\Portal\Form\EntryForms;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\TermGroup;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * What an entry holds, point by point in the order of the flow (R-86). It fills the Übersicht and names the screen an
 * entry without a stored one goes on with (R-85), so both agree on what is empty.
 */
final readonly class EntrySummary
{
    /** The gap of the inquiry address: the flow's own rule for drafts, no publish rule. */
    public const string MISSING_INQUIRY_EMAIL = 'inquiry_email';

    /**
     * @param list<EntrySummaryRow> $rows
     * @param list<EntryScreen>     $empty the screens without a value, in the order of the flow
     */
    private function __construct(
        private array $rows,
        private array $empty,
    ) {
    }

    public static function of(VenueEdit $edit, string $locale, ?Package $requested): self
    {
        $translation = $edit->translation($locale);
        $setting = $edit->mainTerms[TermGroup::Setting->value] ?? null;
        $town = self::filled($edit->town);
        $street = self::filled($edit->header->street);
        $photos = $edit->galleryPhotoCount;
        // The free kind names a kind that stands already, so it never fills the row on its own.
        $ownKind = null === $edit->mainKind ? null : self::filled($translation?->customKind);

        $rows = [
            new EntrySummaryRow('kind', EntryScreen::Kind, VenueEdit::MISSING_MAIN_KIND, $ownKind, null === $edit->mainKind ? [] : [$edit->mainKind]),
            new EntrySummaryRow('setting', EntryScreen::Setting, terms: null === $setting ? [] : [self::term(TermGroup::Setting, $setting)]),
            new EntrySummaryRow('address', EntryScreen::Address, text: self::joined($edit->header->name, $street, $town)),
            new EntrySummaryRow('guests', EntryScreen::Guests, terms: [self::guests($edit)]),
            new EntrySummaryRow('usage', EntryScreen::Guests, terms: self::terms($edit, [TermGroup::Usage])),
            new EntrySummaryRow('package', EntryScreen::Package, terms: [$requested ?? $edit->header->package]),
            self::chips('ceremony', EntryScreen::Ceremony, $edit),
            self::chips('features', EntryScreen::Features, $edit),
            self::chips('food', EntryScreen::Food, $edit),
            new EntrySummaryRow('photos', EntryScreen::Photos, VenueEdit::MISSING_PHOTO, terms: 0 === $photos ? [] : [self::photos($photos)]),
            self::chips('style', EntryScreen::Style, $edit),
            new EntrySummaryRow('text', EntryScreen::Text, VenueEdit::MISSING_SUMMARY, self::filled($translation?->summary)),
            new EntrySummaryRow('hosts_photo', EntryScreen::Contact, terms: null === $edit->hostsPhoto ? [] : [self::photos(1)]),
            new EntrySummaryRow('contact', EntryScreen::Contact, text: self::joined($edit->contactPerson, $edit->phone, $edit->website)),
            new EntrySummaryRow('inquiry_email', EntryScreen::Contact, self::MISSING_INQUIRY_EMAIL, self::filled($edit->inquiryEmail)),
        ];

        $hasValue = [];
        foreach ($rows as $row) {
            $hasValue[$row->screen->value] = ($hasValue[$row->screen->value] ?? false) || $row->isFilled();
        }
        // Three screens where one value of several decides; the number of guests is always there. The row of the package
        // shows Gratis for a location nobody was asked about, so only a paid one counts as an answer.
        $hasValue[EntryScreen::Package->value] = null !== $requested || $edit->header->package->isPaid();
        $hasValue[EntryScreen::Address->value] = null !== $street && null !== $town;
        $hasValue[EntryScreen::Contact->value] = null !== self::filled($edit->inquiryEmail);

        return new self($rows, array_values(array_filter(
            EntryScreen::cases(),
            static fn (EntryScreen $screen): bool => !($hasValue[$screen->value] ?? true),
        )));
    }

    /**
     * @return list<EntrySummaryRow>
     */
    public function rows(): array
    {
        return $this->rows;
    }

    /**
     * The first screen without a value, the Übersicht when there is none.
     */
    public function firstEmpty(): EntryScreen
    {
        return $this->empty[0] ?? EntryScreen::Overview;
    }

    private static function chips(string $code, EntryScreen $screen, VenueEdit $edit): EntrySummaryRow
    {
        return new EntrySummaryRow($code, $screen, terms: self::terms($edit, EntryForms::TERM_GROUPS[$screen->value] ?? []));
    }

    /**
     * @param list<TermGroup> $groups
     *
     * @return list<TranslatableInterface>
     */
    private static function terms(VenueEdit $edit, array $groups): array
    {
        $terms = [];
        foreach ($groups as $group) {
            foreach ($edit->terms[$group->value] ?? [] as $code) {
                $terms[] = self::term($group, $code);
            }
        }

        return $terms;
    }

    private static function term(TermGroup $group, string $code): TranslatableInterface
    {
        return new TranslatableMessage('term.'.$group->value.'.'.$code, [], 'venues');
    }

    private static function photos(int $count): TranslatableInterface
    {
        return new TranslatableMessage('entry.screen.photos.count', ['count' => $count], 'portal');
    }

    private static function guests(VenueEdit $edit): TranslatableInterface
    {
        $ideal = array_unique(array_filter([$edit->capacityIdealMin, $edit->capacityIdealMax], static fn (?int $guests): bool => null !== $guests));

        return new TranslatableMessage('entry.summary.guests', [
            'min' => (string) ($edit->capacityMin ?? 'none'),
            'max' => (string) $edit->capacityMax,
            'ideal' => [] === $ideal ? 'none' : implode('–', $ideal),
        ], 'portal');
    }

    private static function joined(?string ...$parts): ?string
    {
        return self::filled(implode(', ', array_filter(array_map(self::filled(...), $parts), static fn (?string $part): bool => null !== $part)));
    }

    private static function filled(?string $value): ?string
    {
        return '' === trim($value ?? '') ? null : $value;
    }
}
