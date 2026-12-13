<?php

declare(strict_types=1);

namespace App\Geo\CommandHandler;

use App\Geo\Command\SaveRegion;
use App\Geo\Entity\Region;
use App\Geo\Exception\InvalidRegion;
use App\Geo\Exception\RegionSlugReserved;
use App\Geo\Exception\RegionSlugTaken;
use App\Geo\Repository\RegionRepository;
use App\Geo\ValueObject\RegionType;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Routing\ReservedPaths;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Stores a region and answers its id. The slug check runs first for a clear error;
 * uk_regions_slug decides under concurrency, mapped to RegionSlugTaken by flushing here.
 *
 * A changed rule changes which venues the region holds: whoever dispatches this command
 * dispatches Venues\Command\RecomputeVenueRegions afterwards. Geo cannot, it may depend on
 * no other module (D4).
 */
final class SaveRegionHandler implements CommandHandlerInterface
{
    /** D: without it `$` also matches before a closing line feed. */
    private const string SLUG_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/D';
    // The audit subject id holds 64 characters (SaveRegion::auditSubject()).
    private const int MAX_SLUG_LENGTH = 64;
    private const int MAX_NAME_LENGTH = 100;
    private const int MAX_MAIN_KEYWORD_LENGTH = 150;
    private const int MAX_PARENT_STEPS = 10;

    public function __construct(
        private readonly RegionRepository $regions,
        private readonly ReservedPaths $reservedPaths,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function __invoke(SaveRegion $command): string
    {
        $slug = $command->slug;
        if (1 !== preg_match(self::SLUG_PATTERN, $slug) || \strlen($slug) > self::MAX_SLUG_LENGTH) {
            throw InvalidRegion::slugFormat($slug);
        }
        $name = trim($command->name);
        if ('' === $name || mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw InvalidRegion::name();
        }
        $mainKeyword = trim($command->mainKeyword);
        if ('' === $mainKeyword || mb_strlen($mainKeyword) > self::MAX_MAIN_KEYWORD_LENGTH) {
            throw InvalidRegion::mainKeyword();
        }
        if ($this->reservedPaths->isReserved($slug)) {
            throw RegionSlugReserved::forSlug($slug);
        }

        $region = null;
        if (null !== $command->id) {
            $region = $this->find($command->id) ?? throw InvalidRegion::unknown($command->id);
        }
        $holder = $this->regions->findOneBySlug($slug);
        if (null !== $holder && $holder->id() !== $region?->id()) {
            throw RegionSlugTaken::forSlug($slug);
        }

        $parent = null;
        if (null !== $command->parentId) {
            if (RegionType::Hub === $command->type) {
                throw InvalidRegion::hubWithParent();
            }
            $parent = $this->find($command->parentId) ?? throw InvalidRegion::unknownParent($command->parentId);
            $this->refuseParentLoop($region, $parent);
        }

        if (null === $region) {
            $region = new Region($slug, $name, $command->type, $parent, $mainKeyword, $command->isLake, $command->stated, $command->rule);
            $this->em->persist($region);
        } else {
            $region->revise($slug, $name, $command->type, $parent, $mainKeyword, $command->isLake, $command->stated, $command->rule);
        }

        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            throw RegionSlugTaken::forSlug($slug);
        }

        return $region->id();
    }

    /**
     * An id that is no UUID names no region; Postgres would refuse it as a `uuid` value.
     */
    private function find(string $id): ?Region
    {
        return Uuid::isValid($id) ? $this->regions->find($id) : null;
    }

    private function refuseParentLoop(?Region $region, Region $parent): void
    {
        $steps = 0;
        for ($ancestor = $parent; null !== $ancestor; $ancestor = $ancestor->parent()) {
            if ($ancestor->id() === $region?->id() || ++$steps > self::MAX_PARENT_STEPS) {
                throw InvalidRegion::parentLoop();
            }
        }
    }
}
