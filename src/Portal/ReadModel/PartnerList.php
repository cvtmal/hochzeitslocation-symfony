<?php

declare(strict_types=1);

namespace App\Portal\ReadModel;

use App\Media\MediaPaths;
use App\Media\ValueObject\GeneratedImage;
use App\Media\ValueObject\ImageFormat;
use App\Portal\ValueObject\PartnerCategory;
use App\Shared\Translation\EnabledLocale;
use App\Venues\ValueObject\VenueKind;
use Doctrine\DBAL\Connection;

/**
 * The approved partners on `/partner` (#84, R-51), grouped by category: the locations first, then the services in
 * the order of PartnerCategory; a category without an approved partner is left out, and each group runs by name.
 * Nothing but `approved` rows ever reaches the page.
 */
final class PartnerList
{
    /** The logo's width on the page; the form refuses a logo narrower than this, so every partner has it. */
    public const int LOGO_WIDTH = 360;

    private const string ROWS = <<<'SQL'
        SELECT p.id, p.name, p.website, p.category, p.venue_kind, r.name AS region_name, p.logo
        FROM partner_submissions p
        LEFT JOIN regions r ON r.id = p.region_id
        WHERE p.status = 'approved'
        SQL;

    public function __construct(
        private readonly Connection $connection,
        private readonly EnabledLocale $enabledLocale,
    ) {
    }

    /**
     * @return list<PartnerGroup>
     */
    public function approvedByCategory(): array
    {
        $byCategory = [];
        foreach ($this->connection->fetchAllAssociative(self::ROWS) as $row) {
            $byCategory[(string) $row['category']][] = [(string) $row['id'], $this->card($row)];
        }

        $collator = new \Collator($this->enabledLocale->default());
        $groups = [];
        foreach (PartnerCategory::cases() as $category) {
            $entries = $byCategory[$category->value] ?? [];
            if ([] === $entries) {
                continue;
            }
            usort($entries, static fn (array $a, array $b): int => (int) $collator->compare($a[1]->name, $b[1]->name) ?: strcmp($a[0], $b[0]));
            $groups[] = new PartnerGroup($category, array_map(static fn (array $entry): PartnerCard => $entry[1], $entries));
        }

        return $groups;
    }

    /**
     * When the set on `/partner` last changed for the better: the newest decision of an approved partner, null when
     * nobody is approved. Every approval sets `decided_at`.
     */
    public function lastChange(): ?\DateTimeImmutable
    {
        $at = $this->connection->fetchOne("SELECT MAX(decided_at) FROM partner_submissions WHERE status = 'approved'");

        return \is_string($at) ? new \DateTimeImmutable($at) : null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function card(array $row): PartnerCard
    {
        $id = (string) $row['id'];
        $logo = GeneratedImage::fromArray((array) json_decode((string) $row['logo'], true, flags: \JSON_THROW_ON_ERROR));
        $width = \in_array(self::LOGO_WIDTH, $logo->variants->widths, true) ? self::LOGO_WIDTH : $logo->variants->smallest();

        $sources = [];
        foreach ($logo->variants->formats as $format) {
            if (ImageFormat::Jpeg !== $format) {
                $sources[$format->mimeType()] = MediaPaths::partnerLogoUrl($id, $width, $format);
            }
        }

        return new PartnerCard(
            (string) $row['name'],
            (string) $row['website'],
            null === $row['venue_kind'] ? null : VenueKind::from((string) $row['venue_kind']),
            null === $row['region_name'] ? null : (string) $row['region_name'],
            $sources,
            MediaPaths::partnerLogoUrl($id, $width, ImageFormat::Jpeg),
            $width,
            max(1, (int) round($width * $logo->height / $logo->width)),
        );
    }
}
