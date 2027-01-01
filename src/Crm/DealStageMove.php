<?php

declare(strict_types=1);

namespace App\Crm;

use App\Admin\Entity\AdminUser;
use App\Crm\Entity\Activity;
use App\Crm\Entity\ActivityCompany;
use App\Crm\Entity\ActivityDeal;
use App\Crm\Entity\ActivityType;
use App\Crm\Entity\Deal;
use App\Crm\Entity\DealStage;
use App\Crm\ValueObject\LostReason;
use App\Shared\Uid\EntityId;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Moves a deal to another phase and writes the `deal_stage_changed` entry on the timelines of the deal and its
 * Location (D28), for a move by hand and for one by the system (S37). Without an acting user the system moved it. The caller holds the locks, company then deal
 * (D11), decides whether the move is allowed, and flushes. The entry's title and payload are a snapshot: the
 * Location's timeline outlives a deleted deal (D17-d). `lost_reason` is in the payload of a lost deal only, and no
 * screen shows it.
 */
final readonly class DealStageMove
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    public function move(Deal $deal, DealStage $target, ?LostReason $reason, ?string $actingUserId, \DateTimeImmutable $at): void
    {
        $from = $deal->stage();
        $deal->moveTo($target, $reason, $at);

        $payload = ['deal_name' => $deal->name(), 'from' => $from->code(), 'to' => $target->code()];
        if (null !== $deal->lostReason()) {
            $payload['lost_reason'] = $deal->lostReason()->value;
        }

        $activity = new Activity(
            EntityId::generate(),
            $this->em->find(ActivityType::class, ActivityType::DEAL_STAGE_CHANGED) ?? throw new \LogicException('The migration seeds this type.'),
            $at,
            null === $actingUserId ? null : $this->em->getReference(AdminUser::class, $actingUserId),
            $deal->name(),
            null,
            $payload,
        );
        $this->em->persist($activity);
        $this->em->persist(new ActivityDeal($activity, $deal));
        $this->em->persist(new ActivityCompany($activity, $deal->company()));
    }
}
