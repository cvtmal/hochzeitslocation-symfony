<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\ReadModel\ListedVenue;
use App\Crm\ValueObject\EventlokaleRefusal;
use App\Crm\ValueObject\EventlokaleSubject;
use App\Crm\ValueObject\EventlokaleVerdict;
use App\Crm\ValueObject\SheetText;

/**
 * Decides whether a crawled venue may become a listing, against the venues the site has, the refusals of
 * the owner's customer sheet and the other rows of the crawl. Doubt means no listing: an uncertain row is
 * reported, never exported.
 *
 * In this order:
 * - listed: the same folded name and ZIP, the same inquiry e-mail, or the same website host when that host
 *   occurs once in the crawl and once on the site;
 * - refused: an "Absage" row with the same e-mail, host, or folded name in a fitting region;
 * - doubtful: the same name in another ZIP, a host several venues share, a venue of the site within
 *   NEAR_METRES, the name of a refusal in another region, or a second crawl row for the same place.
 *
 * The venues of this batch (`EventlokaleVenueMapper::isBatchKey()`) are not "the site" here, so a rerun
 * decides every row as the first run did. Built once per run; it reads nothing itself.
 */
final class EventlokaleVenueMatcher
{
    public const float NEAR_METRES = 100.0;

    /** Two crawl rows this close that share an e-mail or a host are one place. */
    public const float SAME_PLACE_METRES = 25.0;

    /** Hosts that are no venue's own website, so they prove nothing. */
    private const array SHARED_PLATFORMS = ['facebook.com', 'm.facebook.com', 'instagram.com', 'linktr.ee', 'youtube.com', 'google.com', 'sites.google.com', 'eventlokale.ch'];

    private const float EARTH_RADIUS_METRES = 6371000.0;

    /** @var array<string, list<ListedVenue>> */
    private array $venuesByName = [];

    /** @var array<string, ListedVenue> */
    private array $venuesByEmail = [];

    /** @var array<string, list<ListedVenue>> */
    private array $venuesByHost = [];

    /** @var list<ListedVenue> */
    private array $venuesWithPin = [];

    /** @var array<string, int> */
    private array $crawlHosts = [];

    /** @var array<string, list<EventlokaleSubject>> */
    private array $crawlByNameAndZip = [];

    /**
     * @param list<ListedVenue>        $venues   every venue of the site
     * @param list<EventlokaleRefusal> $refusals
     * @param list<EventlokaleSubject> $subjects every row of the crawl
     */
    public function __construct(
        array $venues,
        private readonly array $refusals,
        private readonly array $subjects,
    ) {
        foreach ($venues as $venue) {
            if (EventlokaleVenueMapper::isBatchKey($venue->contentKey)) {
                continue;
            }
            if ('' !== $venue->nameKey) {
                $this->venuesByName[$venue->nameKey][] = $venue;
            }
            if (null !== $venue->email && '' !== $venue->email) {
                $this->venuesByEmail[$venue->email] ??= $venue;
            }
            $host = self::host($venue->website);
            if (null !== $host) {
                $this->venuesByHost[$host][] = $venue;
            }
            if (null !== $venue->lat && null !== $venue->lng) {
                $this->venuesWithPin[] = $venue;
            }
        }
        foreach ($subjects as $subject) {
            if (null !== $subject->host) {
                $this->crawlHosts[$subject->host] = ($this->crawlHosts[$subject->host] ?? 0) + 1;
            }
            if ('' !== $subject->nameKey && null !== $subject->zip) {
                $this->crawlByNameAndZip[$subject->nameKey.'|'.$subject->zip][] = $subject;
            }
        }
    }

    /** The comparable host of a website, or null for none and for a platform many venues share. */
    public static function host(?string $website): ?string
    {
        $host = SheetText::host($website);

        return null === $host || \in_array($host, self::SHARED_PLATFORMS, true) ? null : $host;
    }

    public static function metres(float $latA, float $lngA, float $latB, float $lngB): float
    {
        $phiA = deg2rad($latA);
        $phiB = deg2rad($latB);
        $half = sin(($phiB - $phiA) / 2) ** 2 + cos($phiA) * cos($phiB) * sin(deg2rad($lngB - $lngA) / 2) ** 2;

        return 2 * self::EARTH_RADIUS_METRES * asin(min(1.0, sqrt($half)));
    }

    public function match(EventlokaleSubject $subject): EventlokaleVerdict
    {
        return $this->listed($subject) ?? $this->refused($subject) ?? $this->doubtful($subject) ?? EventlokaleVerdict::export();
    }

    private function listed(EventlokaleSubject $subject): ?EventlokaleVerdict
    {
        foreach ($this->venuesByName[$subject->nameKey] ?? [] as $venue) {
            if (null !== $subject->zip && \in_array($subject->zip, $venue->zips, true)) {
                return EventlokaleVerdict::listed('same name and ZIP', $venue->number);
            }
        }
        if (null !== $subject->email && isset($this->venuesByEmail[$subject->email])) {
            return EventlokaleVerdict::listed('same inquiry e-mail', $this->venuesByEmail[$subject->email]->number);
        }
        if (null !== $subject->host && 1 === ($this->crawlHosts[$subject->host] ?? 0) && 1 === \count($this->venuesByHost[$subject->host] ?? [])) {
            return EventlokaleVerdict::listed('same website', $this->venuesByHost[$subject->host][0]->number);
        }

        return null;
    }

    private function refused(EventlokaleSubject $subject): ?EventlokaleVerdict
    {
        foreach ($this->refusals as $refusal) {
            if (null !== $subject->email && $refusal->email === $subject->email) {
                return EventlokaleVerdict::refused(\sprintf('customer sheet row %d (Absage): same e-mail', $refusal->row));
            }
            if (null !== $subject->host && $refusal->host === $subject->host) {
                return EventlokaleVerdict::refused(\sprintf('customer sheet row %d (Absage): same website', $refusal->row));
            }
            if ('' !== $subject->nameKey && $refusal->nameKey === $subject->nameKey && $this->fits($refusal, $subject)) {
                return EventlokaleVerdict::refused(\sprintf('customer sheet row %d (Absage): same name', $refusal->row));
            }
        }

        return null;
    }

    private function doubtful(EventlokaleSubject $subject): ?EventlokaleVerdict
    {
        foreach ($this->venuesByName[$subject->nameKey] ?? [] as $venue) {
            return EventlokaleVerdict::doubtful('same name in another ZIP', $venue->number);
        }
        if (null !== $subject->host && isset($this->venuesByHost[$subject->host])) {
            return EventlokaleVerdict::doubtful('website shared by several venues', $this->venuesByHost[$subject->host][0]->number);
        }
        if (null !== $subject->lat && null !== $subject->lng) {
            foreach ($this->venuesWithPin as $venue) {
                \assert(null !== $venue->lat && null !== $venue->lng);
                if (self::metres($subject->lat, $subject->lng, $venue->lat, $venue->lng) <= self::NEAR_METRES) {
                    return EventlokaleVerdict::doubtful(\sprintf('a venue within %d m', (int) self::NEAR_METRES), $venue->number);
                }
            }
        }
        foreach ($this->refusals as $refusal) {
            if ('' !== $subject->nameKey && $refusal->nameKey === $subject->nameKey) {
                return EventlokaleVerdict::doubtful(\sprintf('customer sheet row %d (Absage): same name, another region', $refusal->row));
            }
        }
        $twin = $this->twin($subject);
        if (null !== $twin) {
            return EventlokaleVerdict::doubtful(\sprintf('crawl row %d is the same place', $twin->id));
        }

        return null;
    }

    /** The sheet's region is unknown, the ZIP is, or one of the ZIP's cantons lies in the region. */
    private function fits(EventlokaleRefusal $refusal, EventlokaleSubject $subject): bool
    {
        if (!$refusal->region->isKnown() || [] === $subject->cantonCodes) {
            return true;
        }

        return [] !== array_intersect($refusal->region->codes(), $subject->cantonCodes);
    }

    /** Another crawl row for the same place: the same name and ZIP, or next door with the same e-mail or host. */
    private function twin(EventlokaleSubject $subject): ?EventlokaleSubject
    {
        if (null !== $subject->zip) {
            foreach ($this->crawlByNameAndZip[$subject->nameKey.'|'.$subject->zip] ?? [] as $other) {
                if ($other->id !== $subject->id) {
                    return $other;
                }
            }
        }
        if (null === $subject->lat || null === $subject->lng) {
            return null;
        }
        foreach ($this->subjects as $other) {
            if ($other->id === $subject->id || null === $other->lat || null === $other->lng) {
                continue;
            }
            $shares = (null !== $subject->email && $other->email === $subject->email) || (null !== $subject->host && $other->host === $subject->host);
            if ($shares && self::metres($subject->lat, $subject->lng, $other->lat, $other->lng) <= self::SAME_PLACE_METRES) {
                return $other;
            }
        }

        return null;
    }
}
