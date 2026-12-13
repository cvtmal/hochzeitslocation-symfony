<?php

declare(strict_types=1);

namespace App\Venues;

use App\Venues\Entity\Venue;
use App\Venues\Entity\VenuePartner;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\ValueObject\PartnerCategory;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Replaces a venue's Partner-Dienstleister as a whole (#70, R D6), for the CMS card and the import alike. The rows
 * have no mutator and nothing references their ids, so a change deletes every row and inserts the list at positions
 * 1…n. The deletes are flushed before the inserts are persisted, because Doctrine inserts before it deletes and
 * uk_venue_partners_venue_id_position is not deferrable. The inserts happen at the caller's flush.
 *
 * Texts are trimmed and an empty website is NULL. The form drops blank rows; a row left without a name, or with a
 * website that does not start with `http(s)://`, is VenueRuleViolation::partnerIncomplete() here (the import's
 * path to the same refusal; Step 7.2 expects it). The length (≤ 500) is the form's and the column's.
 */
final class PartnerSet
{
    /** chk_venue_partners_position. */
    public const int MAX = 30;

    /** chk_venue_partners_website (the column holds at most 500 characters). */
    private const string WEBSITE = '~\Ahttps?://~';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly VenueRows $rows,
    ) {
    }

    /**
     * Answers whether anything changed: the same values in the same order write nothing.
     *
     * @param list<array{category: PartnerCategory, name: string, website: ?string}> $rows
     *
     * @throws VenueRuleViolation more than MAX rows, or a row without a name
     */
    public function replace(Venue $venue, array $rows): bool
    {
        if (\count($rows) > self::MAX) {
            throw VenueRuleViolation::tooManyPartners();
        }
        $wanted = array_map(self::normalise(...), $rows);

        $current = $this->rows->partners($venue);
        $stored = array_map(static fn (VenuePartner $partner): array => [
            'category' => $partner->category(),
            'name' => $partner->name(),
            'website' => $partner->website(),
        ], $current);
        if ($stored === $wanted) {
            return false;
        }

        foreach ($current as $partner) {
            $this->em->remove($partner);
        }
        $this->em->flush();

        foreach ($wanted as $index => $row) {
            $this->em->persist(new VenuePartner($venue, $index + 1, $row['category'], $row['name'], $row['website']));
        }

        return true;
    }

    /**
     * @param array{category: PartnerCategory, name: string, website: ?string} $row
     *
     * @return array{category: PartnerCategory, name: string, website: ?string}
     */
    private static function normalise(array $row): array
    {
        $name = trim($row['name']);
        if ('' === $name) {
            throw VenueRuleViolation::partnerIncomplete();
        }
        $website = trim((string) $row['website']);
        if ('' !== $website && 1 !== preg_match(self::WEBSITE, $website)) {
            throw VenueRuleViolation::partnerIncomplete();
        }

        return [
            'category' => $row['category'],
            'name' => $name,
            'website' => '' === $website ? null : $website,
        ];
    }
}
