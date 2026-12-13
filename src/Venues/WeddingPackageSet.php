<?php

declare(strict_types=1);

namespace App\Venues;

use App\Venues\Entity\Venue;
use App\Venues\Entity\VenueWeddingPackage;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\ValueObject\PriceUnit;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Replaces a venue's Hochzeitspakete as a whole (#70, R D6), for the CMS card and the import alike. The rows have no
 * mutator and nothing references their ids, so a change deletes every row and inserts the list at positions 1…n.
 * The deletes are flushed before the inserts are persisted, because Doctrine inserts before it deletes and
 * uk_venue_wedding_packages_venue_id_position is not deferrable. The inserts happen at the caller's flush.
 *
 * Texts are trimmed and an empty content is NULL. The form drops blank rows; a row left without a title here is
 * VenueRuleViolation::weddingPackageIncomplete(). The ranges are the form's and the CHECKs'.
 */
final class WeddingPackageSet
{
    /** chk_venue_wedding_packages_position. */
    public const int MAX = 20;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly VenueRows $rows,
    ) {
    }

    /**
     * Answers whether anything changed: the same values in the same order write nothing.
     *
     * @param list<array{title: string, priceRappen: int, priceUnit: PriceUnit, content: ?string, minGuests: ?int}> $rows
     *
     * @throws VenueRuleViolation more than MAX rows, or a row without a title
     */
    public function replace(Venue $venue, array $rows): bool
    {
        if (\count($rows) > self::MAX) {
            throw VenueRuleViolation::tooManyWeddingPackages();
        }
        $wanted = array_map(self::normalise(...), $rows);

        $current = $this->rows->weddingPackages($venue);
        $stored = array_map(static fn (VenueWeddingPackage $package): array => [
            'title' => $package->title(),
            'priceRappen' => $package->priceRappen(),
            'priceUnit' => $package->priceUnit(),
            'content' => $package->content(),
            'minGuests' => $package->minGuests(),
        ], $current);
        if ($stored === $wanted) {
            return false;
        }

        foreach ($current as $package) {
            $this->em->remove($package);
        }
        $this->em->flush();

        foreach ($wanted as $index => $row) {
            $this->em->persist(new VenueWeddingPackage($venue, $index + 1, $row['title'], $row['priceRappen'], $row['priceUnit'], $row['content'], $row['minGuests']));
        }

        return true;
    }

    /**
     * @param array{title: string, priceRappen: int, priceUnit: PriceUnit, content: ?string, minGuests: ?int} $row
     *
     * @return array{title: string, priceRappen: int, priceUnit: PriceUnit, content: ?string, minGuests: ?int}
     */
    private static function normalise(array $row): array
    {
        $title = trim($row['title']);
        if ('' === $title) {
            throw VenueRuleViolation::weddingPackageIncomplete();
        }
        $content = trim((string) $row['content']);

        return [
            'title' => $title,
            'priceRappen' => $row['priceRappen'],
            'priceUnit' => $row['priceUnit'],
            'content' => '' === $content ? null : $content,
            'minGuests' => $row['minGuests'],
        ];
    }
}
