<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Crm\Command\WinDeal;
use App\Crm\CompanyStageSync;
use App\Crm\DealName;
use App\Crm\DealStageMove;
use App\Crm\Entity\DealStage;
use App\Crm\Entity\Task;
use App\Crm\Exception\NoTaskAssignee;
use App\Crm\Exception\PackageNotForSale;
use App\Crm\Exception\StaleProperty;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\DealRepository;
use App\Crm\Repository\DealStageRepository;
use App\Crm\Repository\TaskRepository;
use App\Crm\TaskAssignee;
use App\Crm\ValueObject\TaskDueDate;
use App\Crm\ValueObject\TaskKind;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Translation\EnabledLocale;
use App\Shared\Uid\EntityId;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Under the locks, company then deal (D11): package, price and the move to won, and the task «Rechnung stellen» on the
 * deal, due today. A deal has one such task: leaving won removes an open one, and a done one is not repeated when the
 * deal is won again. Its assignee is an admin and never the deal's owner, who is sales. The Eintrag stays as it is (S36): activating is a step of its own.
 *
 * It keeps no state and sends nothing, so another handler may dispatch the command inside its own transaction.
 */
final class WinDealHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly DealStageRepository $stages,
        private readonly TaskRepository $tasks,
        private readonly TaskAssignee $assignees,
        private readonly DealStageMove $stageMove,
        private readonly DealName $names,
        private readonly CompanyStageSync $stageSync,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        private readonly EnabledLocale $locales,
    ) {
    }

    public function __invoke(WinDeal $command): void
    {
        $companyId = $this->deals->companyIdOf($command->dealId);
        $this->companies->lock($companyId);
        $deal = $this->deals->lock($command->dealId);

        if ($deal->stage()->isWon()) {
            return;
        }
        if ($command->expected !== $deal->stage()->code()) {
            throw StaleProperty::forField('stage');
        }
        if (!$command->package->isPaid()) {
            throw PackageNotForSale::forPackage($command->package);
        }

        $now = $this->clock->now();
        $deal->changePackage($command->package);
        $this->names->follow($deal);
        $deal->changeAmount($command->amountRappen);
        $this->stageMove->move($deal, $this->stages->get(DealStage::WON), null, $command->actingUserId, $now);

        if (null === $this->tasks->invoiceOf($deal->id())) {
            $this->em->persist(new Task(
                EntityId::generate(),
                $this->translator->trans('task.invoice_title', [], 'crm', $this->locales->default()),
                new \DateTimeImmutable(TaskDueDate::today($now)),
                $this->assignees->among() ?? throw NoTaskAssignee::forDeal($deal->id()),
                null,
                deal: $deal,
                kind: TaskKind::Invoice,
            ));
        }

        $this->em->flush();
        $this->stageSync->afterDealChange($companyId, false);
    }
}
