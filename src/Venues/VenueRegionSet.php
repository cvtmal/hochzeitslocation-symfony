<?php

declare(strict_types=1);

namespace App\Venues;

use App\Geo\Entity\Region;
use App\Geo\ReadModel\RegionMatcher;
use App\Geo\Repository\RegionRepository;
use App\Venues\Entity\Venue;
use App\Venues\Entity\VenueRegion;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\ValueObject\RegionCandidate;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueRegionChange;
use App\Venues\ValueObject\VenueRegionSource;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Writes a venue's rows in `venue_regions` (#60, S20): the regions whose rule holds the
 * venue's place (source `rule`), the regions stated for it by hand (source `stated`, also
 * when the rule matches too), and exactly one primary region whenever there is a region.
 *
 * recompute() keeps what was stated and a locked primary, and takes everything else from the
 * rules; change() is the CMS card: it sets the stated regions and the primary. An unlocked
 * primary is always RegionCandidate::propose()'s.
 *
 * VenueRegion has no mutator, so a change is a delete and an insert (DQL DELETE now, the
 * inserts at the caller's flush), as VenueTermSet does. A venue whose rows would stay the
 * same is not written at all.
 *
 * The lake rule (#68, R-2): a venue in a region with `is_lake`, by rule or stated, gets the
 * term `setting.lake`, whether or not its rows change. It only ever adds the term (no source
 * flag tells the system's `lake` from staff's), so leaving a lake region keeps it.
 */
final class VenueRegionSet
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RegionMatcher $matcher,
        private readonly RegionRepository $regions,
        private readonly VenueTermSet $terms,
    ) {
    }

    /**
     * After the venue's place or a region's rule changed. With $dryRun nothing is written
     * and the answer says what would happen.
     */
    public function recompute(Venue $venue, bool $dryRun = false): VenueRegionChange
    {
        $current = $this->currentRows($venue);
        $statedIds = [];
        $lockedPrimary = null;
        foreach ($current as $regionId => $row) {
            if (VenueRegionSource::Stated === $row['source']) {
                $statedIds[] = $regionId;
            }
            if ($row['primary'] && $row['locked']) {
                $lockedPrimary = $regionId;
            }
        }

        $candidates = $this->candidates($venue, $statedIds);
        $keepsLocked = null !== $lockedPrimary && isset($candidates[$lockedPrimary]);
        $primary = $keepsLocked ? $lockedPrimary : RegionCandidate::propose($candidates);

        $lakeAdded = $this->applyLakeRule($venue, $candidates, $dryRun);

        return $this->write($venue, $current, $candidates, $statedIds, $primary, $keepsLocked, null !== $lockedPrimary && !$keepsLocked, $lakeAdded, $dryRun);
    }

    /**
     * The CMS card: the regions stated by hand and the primary region. A null primary means
     * "the proposal", and cannot be locked.
     *
     * @param array<string> $statedRegionIds
     *
     * @throws VenueRuleViolation a region that cannot be stated, or a primary the venue is not in
     */
    public function change(Venue $venue, array $statedRegionIds, ?string $primaryRegionId, bool $primaryLocked): VenueRegionChange
    {
        $statedIds = [];
        foreach ($statedRegionIds as $id) {
            // Postgres answers a non-UUID with SQLSTATE 22P02, which is no domain error.
            if (!Uuid::isValid($id)) {
                throw VenueRuleViolation::regionNotStatable();
            }
            $statedIds[] = strtolower($id);
        }
        $statedIds = array_values(array_unique($statedIds));

        $current = $this->currentRows($venue);
        $this->assertStatable($statedIds, $current);

        $candidates = $this->candidates($venue, $statedIds);
        if (null === $primaryRegionId) {
            if ($primaryLocked) {
                throw VenueRuleViolation::primaryRegionNotAssigned();
            }
            $primary = RegionCandidate::propose($candidates);
        } else {
            $primary = strtolower($primaryRegionId);
            if (!isset($candidates[$primary])) {
                throw VenueRuleViolation::primaryRegionNotAssigned();
            }
        }

        $lakeAdded = $this->applyLakeRule($venue, $candidates, false);

        return $this->write($venue, $current, $candidates, $statedIds, $primary, $primaryLocked, false, $lakeAdded, false);
    }

    /**
     * Adds `setting.lake` when one of the venue's regions to be is a lake; with $dryRun it only
     * says whether it would. The insert happens at the caller's flush.
     *
     * @param array<string, RegionCandidate> $candidates
     */
    private function applyLakeRule(Venue $venue, array $candidates, bool $dryRun): bool
    {
        if ([] === array_filter($candidates, static fn (RegionCandidate $candidate): bool => $candidate->isLake)) {
            return false;
        }

        return $dryRun
            ? !$this->terms->has($venue, TermGroup::Setting, 'lake')
            : $this->terms->ensure($venue, TermGroup::Setting, 'lake');
    }

    /**
     * @return array<string, array{source: VenueRegionSource, primary: bool, locked: bool}> by region id
     */
    private function currentRows(Venue $venue): array
    {
        $rows = [];
        foreach ($this->em->getConnection()->fetchAllAssociative(
            'SELECT region_id, source, is_primary, primary_locked FROM venue_regions WHERE venue_id = :venue',
            ['venue' => $venue->id()],
        ) as $row) {
            \assert(\is_string($row['region_id']));
            \assert(\is_string($row['source']));
            \assert(\is_bool($row['is_primary']));
            \assert(\is_bool($row['primary_locked']));

            $rows[$row['region_id']] = [
                'source' => VenueRegionSource::from($row['source']),
                'primary' => $row['is_primary'],
                'locked' => $row['primary_locked'],
            ];
        }

        return $rows;
    }

    /**
     * A region may be stated when it is marked so, or when the venue already has it stated
     * (the mark was taken off the region later; unstating stays the editor's choice).
     *
     * @param list<string>                                                                 $statedIds
     * @param array<string, array{source: VenueRegionSource, primary: bool, locked: bool}> $current
     */
    private function assertStatable(array $statedIds, array $current): void
    {
        $new = array_values(array_filter(
            $statedIds,
            static fn (string $id): bool => VenueRegionSource::Stated !== ($current[$id]['source'] ?? null),
        ));
        if ([] === $new) {
            return;
        }

        $statable = [];
        foreach ($this->regions->findBy(['id' => $new]) as $region) {
            if ($region->stated()) {
                $statable[$region->id()] = true;
            }
        }
        foreach ($new as $id) {
            if (!isset($statable[$id])) {
                throw VenueRuleViolation::regionNotStatable();
            }
        }
    }

    /**
     * The venue's regions to be: every match of the rules and every stated region, a
     * stated-only one without part or distance.
     *
     * @param list<string> $statedIds
     *
     * @return array<string, RegionCandidate> by region id
     */
    private function candidates(Venue $venue, array $statedIds): array
    {
        $candidates = [];
        foreach ($this->matcher->forPlace($venue->canton()?->code(), $venue->town()?->id(), $venue->lat(), $venue->lng()) as $match) {
            $candidates[$match->regionId] = new RegionCandidate($match->regionId, $match->type, $match->part, $match->distanceKm, $match->name, $match->slug, $match->isLake);
        }

        $statedOnly = array_values(array_filter($statedIds, static fn (string $id): bool => !isset($candidates[$id])));
        if ([] !== $statedOnly) {
            foreach ($this->regions->findBy(['id' => $statedOnly]) as $region) {
                $candidates[$region->id()] = new RegionCandidate($region->id(), $region->type(), null, null, $region->name(), $region->slug(), $region->isLake());
            }
        }

        return $candidates;
    }

    /**
     * @param array<string, array{source: VenueRegionSource, primary: bool, locked: bool}> $current
     * @param array<string, RegionCandidate>                                               $candidates
     * @param list<string>                                                                 $statedIds
     */
    private function write(
        Venue $venue,
        array $current,
        array $candidates,
        array $statedIds,
        ?string $primary,
        bool $primaryLocked,
        bool $lockedPrimaryLost,
        bool $lakeAdded,
        bool $dryRun,
    ): VenueRegionChange {
        $desired = [];
        foreach (array_keys($candidates) as $regionId) {
            $desired[$regionId] = [
                'source' => \in_array($regionId, $statedIds, true) ? VenueRegionSource::Stated : VenueRegionSource::Rule,
                'primary' => $regionId === $primary,
                'locked' => $regionId === $primary && $primaryLocked,
            ];
        }
        ksort($desired);
        ksort($current);
        if ($desired === $current) {
            return new VenueRegionChange(false, \count($desired), false, $lakeAdded);
        }

        if (!$dryRun) {
            $this->forgetManaged($venue);
            $this->em->createQuery(\sprintf('DELETE FROM %s x WHERE x.venue = :venue', VenueRegion::class))
                ->setParameter('venue', $venue)
                ->execute();
            foreach ($desired as $regionId => $row) {
                $region = $this->em->getReference(Region::class, $regionId) ?? throw new \LogicException('Region has no subclass, so a reference always resolves.');
                $this->em->persist(new VenueRegion($venue, $region, $row['source'], $row['primary'], $row['locked']));
            }
        }

        return new VenueRegionChange(true, \count($desired), $lockedPrimaryLost, $lakeAdded);
    }

    /**
     * Detaches the venue's loaded rows, so the new rows (same composite id) do not collide
     * with them in the identity map.
     */
    private function forgetManaged(Venue $venue): void
    {
        foreach ($this->em->getUnitOfWork()->getIdentityMap()[VenueRegion::class] ?? [] as $row) {
            if ($row instanceof VenueRegion && $row->venue() === $venue) {
                $this->em->detach($row);
            }
        }
    }
}
