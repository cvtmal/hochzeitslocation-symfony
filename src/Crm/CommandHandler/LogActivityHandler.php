<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Admin\Entity\AdminUser;
use App\Admin\Extension\TimelineActivityTypeRegistry;
use App\Crm\Command\LogActivity;
use App\Crm\DealStageMove;
use App\Crm\Entity\Activity;
use App\Crm\Entity\ActivityCompany;
use App\Crm\Entity\ActivityDeal;
use App\Crm\Entity\ActivityType;
use App\Crm\Entity\DealStage;
use App\Crm\Exception\ActivityReadOnly;
use App\Crm\Exception\InvalidPropertyValue;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\DealRepository;
use App\Crm\Repository\DealStageRepository;
use App\Crm\ValueObject\PropertyValue;
use App\Crm\ValueObject\RecordKind;
use App\Shared\Messenger\CommandHandlerInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Writes a manual entry (P7: `body` only) and links it. An entry on a deal also goes on its company, so it shows on
 * both timelines; one on a company stays there (P8). The record is locked, so a delete either sees the new link or
 * this handler sees the record gone. A deal locks company first (D11). The first contact on a new deal also moves it
 * to `contacted` (S37); the move carries the time of saving, not the entry's own, which may lie days back.
 */
final class LogActivityHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly TimelineActivityTypeRegistry $types,
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly DealStageRepository $stages,
        private readonly DealStageMove $stageMove,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(LogActivity $command): void
    {
        $type = $this->types->isComposable($command->type) ? $this->em->find(ActivityType::class, $command->type) : null;
        if (null === $type) {
            throw ActivityReadOnly::forType($command->type);
        }
        $body = PropertyValue::canonical($command->body) ?? throw InvalidPropertyValue::required('body');

        $activity = new Activity(
            $command->id,
            $type,
            $command->occurredAt,
            $this->em->getReference(AdminUser::class, $command->actingUserId),
            null,
            $body,
        );

        $links = match ($command->kind) {
            RecordKind::Company => [new ActivityCompany($activity, $this->companies->lock($command->recordId))],
            RecordKind::Deal => $this->dealLinks($activity, $command->recordId, $command->actingUserId),
        };

        $this->em->persist($activity);
        foreach ($links as $link) {
            $this->em->persist($link);
        }
    }

    /**
     * @return list<ActivityCompany|ActivityDeal>
     */
    private function dealLinks(Activity $activity, string $dealId, string $actingUserId): array
    {
        $company = $this->companies->lock($this->deals->companyIdOf($dealId));
        $deal = $this->deals->lock($dealId);

        if (\in_array($activity->type()->code(), ActivityType::CONTACTS, true) && DealStage::NEW === $deal->stage()->code()) {
            $this->stageMove->move($deal, $this->stages->get(DealStage::CONTACTED), null, $actingUserId, $this->clock->now());
        }

        return [new ActivityDeal($activity, $deal), new ActivityCompany($activity, $company)];
    }
}
