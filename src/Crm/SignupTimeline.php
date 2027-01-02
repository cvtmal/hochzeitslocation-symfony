<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\Entity\Activity;
use App\Crm\Entity\ActivityCompany;
use App\Crm\Entity\ActivityDeal;
use App\Crm\Entity\ActivityType;
use App\Crm\Entity\Deal;
use App\Shared\Uid\EntityId;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * One entry of a self sign-up on its deal and its Location.
 */
final readonly class SignupTimeline
{
    public function __construct(
        private EntityManagerInterface $em,
        private ClockInterface $clock,
    ) {
    }

    public function add(Deal $deal, string $title, ?string $body = null): void
    {
        $activity = new Activity(
            EntityId::generate(),
            $this->em->getReference(ActivityType::class, ActivityType::PACKAGE_REQUEST) ?? throw new \LogicException('ActivityType has no subclass, so a reference always resolves.'),
            $this->clock->now(),
            null,
            $title,
            $body,
        );
        $this->em->persist($activity);
        $this->em->persist(new ActivityDeal($activity, $deal));
        $this->em->persist(new ActivityCompany($activity, $deal->company()));
    }
}
