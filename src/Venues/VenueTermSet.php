<?php

declare(strict_types=1);

namespace App\Venues;

use App\Venues\Entity\Venue;
use App\Venues\Entity\VenueTerm;
use App\Venues\Repository\TaxonomyTermRepository;
use App\Venues\ValueObject\TermGroup;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Replaces a venue's terms group by group (#24, D16). Only the listed groups change, so the
 * CMS cards that own different groups (Merkmale, Hochzeit) never wipe each other.
 *
 * VenueTerm has no mutator, so a change is a delete and an insert, in the order the import
 * uses (DQL DELETE now, the inserts at the caller's flush). The caller checks the codes and
 * that a main term is among them (a form rule); a violation here is a programming error.
 * ensure() adds a single term without touching the rest of its group.
 */
final class VenueTermSet
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TaxonomyTermRepository $terms,
    ) {
    }

    /**
     * @param array<string, list<string>> $codesByGroup TermGroup value → the selected codes
     * @param array<string, string|null>  $mainByGroup  TermGroup value → the main code, null for none.
     *                                                  A listed group without an entry keeps its main
     *                                                  term while that term stays selected. Since #83
     *                                                  only `setting` has a main term (`suitable_for`
     *                                                  was dropped).
     */
    public function replace(Venue $venue, array $codesByGroup, array $mainByGroup): void
    {
        if ([] === $codesByGroup) {
            return;
        }
        $groups = array_map(TermGroup::from(...), array_keys($codesByGroup));
        $mains = $mainByGroup + $this->currentMains($venue, $groups);

        $this->forgetManaged($venue, $groups);
        $this->em->createQuery(\sprintf('DELETE FROM %s x WHERE x.venue = :venue AND x.termGroup IN (:groups)', VenueTerm::class))
            ->setParameter('venue', $venue)
            ->setParameter('groups', array_map(static fn (TermGroup $group): string => $group->value, $groups))
            ->execute();

        foreach ($groups as $group) {
            $codes = $codesByGroup[$group->value];
            $main = $mains[$group->value] ?? null;
            if (null !== $main && !\in_array($main, $codes, true)) {
                if (\array_key_exists($group->value, $mainByGroup)) {
                    throw new \InvalidArgumentException(\sprintf('The main %s term "%s" is not selected.', $group->value, $main));
                }
                $main = null; // the kept main term was deselected
            }
            $byCode = [];
            foreach ($this->terms->byGroup($group) as $term) {
                $byCode[$term->code()] = $term;
            }
            foreach (array_unique($codes) as $code) {
                $term = $byCode[$code] ?? throw new \InvalidArgumentException(\sprintf('Unknown %s term "%s".', $group->value, $code));
                $this->em->persist(new VenueTerm($venue, $term, $main === $code));
            }
        }
    }

    /**
     * Adds one term the venue does not have yet, and leaves every other term alone (#68: the
     * system's `setting.lake`). The new term is the group's main term only when the group has
     * none. Answers whether it added the term; the insert happens at the caller's flush.
     */
    public function ensure(Venue $venue, TermGroup $group, string $code): bool
    {
        [$codes, $hasMain] = $this->groupState($venue, $group);
        if (\in_array($code, $codes, true)) {
            return false;
        }

        foreach ($this->terms->byGroup($group) as $term) {
            if ($term->code() === $code) {
                $this->em->persist(new VenueTerm($venue, $term, !$hasMain));

                return true;
            }
        }

        throw new \InvalidArgumentException(\sprintf('Unknown %s term "%s".', $group->value, $code));
    }

    /**
     * Whether the venue has the term, flushed or about to be: what ensure() would not add.
     */
    public function has(Venue $venue, TermGroup $group, string $code): bool
    {
        return \in_array($code, $this->groupState($venue, $group)[0], true);
    }

    /**
     * The group's codes and whether one of them is the main term: the stored rows plus the rows
     * persisted but not flushed yet (a caller may have replaced the group in the same unit of
     * work; replace() deletes the stored rows at once, so they are never counted twice).
     *
     * @return array{list<string>, bool}
     */
    private function groupState(Venue $venue, TermGroup $group): array
    {
        $codes = [];
        $hasMain = false;
        foreach ($this->em->getConnection()->fetchAllAssociative(
            'SELECT term_code, is_main FROM venue_terms WHERE venue_id = :venue AND term_group = :group',
            ['venue' => $venue->id(), 'group' => $group->value],
        ) as $row) {
            \assert(\is_string($row['term_code']));
            $codes[] = $row['term_code'];
            $hasMain = $hasMain || true === $row['is_main'];
        }
        foreach ($this->em->getUnitOfWork()->getScheduledEntityInsertions() as $pending) {
            if ($pending instanceof VenueTerm && $pending->venue() === $venue && $pending->termGroup() === $group) {
                $codes[] = $pending->termCode();
                $hasMain = $hasMain || $pending->isMain();
            }
        }

        return [$codes, $hasMain];
    }

    /**
     * @param list<TermGroup> $groups
     *
     * @return array<string, string> TermGroup value → the current main code
     */
    private function currentMains(Venue $venue, array $groups): array
    {
        /** @var array<string, string> $mains */
        $mains = $this->em->getConnection()->fetchAllKeyValue(
            'SELECT term_group, term_code FROM venue_terms WHERE venue_id = :venue AND is_main AND term_group IN (:groups)',
            ['venue' => $venue->id(), 'groups' => array_map(static fn (TermGroup $group): string => $group->value, $groups)],
            ['groups' => ArrayParameterType::STRING],
        );

        return $mains;
    }

    /**
     * Detaches loaded rows of the replaced groups, so the new rows (same composite id) do not
     * collide with them in the identity map.
     *
     * @param list<TermGroup> $groups
     */
    private function forgetManaged(Venue $venue, array $groups): void
    {
        foreach ($this->em->getUnitOfWork()->getIdentityMap()[VenueTerm::class] ?? [] as $row) {
            if ($row instanceof VenueTerm && $row->venue() === $venue && \in_array($row->termGroup(), $groups, true)) {
                $this->em->detach($row);
            }
        }
    }
}
