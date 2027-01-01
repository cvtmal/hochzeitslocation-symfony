<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Admin\Entity\AdminUser;
use App\Crm\Command\RecordContractCancellation;
use App\Crm\EndingContract;
use App\Crm\Entity\Renewal;
use App\Crm\Entity\Task;
use App\Crm\Exception\NoTaskAssignee;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\DealRepository;
use App\Crm\Repository\RenewalRepository;
use App\Crm\Repository\TaskRepository;
use App\Crm\TaskAssignee;
use App\Crm\ValueObject\TaskKind;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Translation\EnabledLocale;
use App\Shared\Uid\EntityId;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Records that a contract ends with its running term (S41). The next term is neither invoiced nor reminded of, so both
 * open tasks are done, and the deal's sales person gets «Paket zurückstufen» for the end date: nothing changes the
 * Eintrag by itself (S36). A late cancellation counts too; whether it is accepted is for the person to decide.
 * Recorded twice, the first one stays. Locks company, then deal (D11).
 */
final class RecordContractCancellationHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly RenewalRepository $renewals,
        private readonly TaskRepository $tasks,
        private readonly TaskAssignee $assignees,
        private readonly EndingContract $contracts,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        private readonly EnabledLocale $locales,
    ) {
    }

    public function __invoke(RecordContractCancellation $command): void
    {
        $this->companies->lock($this->deals->companyIdOf($command->dealId));
        $deal = $this->deals->lock($command->dealId);
        $now = $this->clock->now();
        $end = $this->contracts->endOf($deal, $command->expectedEndOn, $now);

        $renewal = $this->renewals->of($deal->id(), $end);
        if (null !== $renewal?->cancelledAt()) {
            return;
        }
        if (null === $renewal) {
            $renewal = new Renewal($command->id, $deal, $end);
            $this->renewals->add($renewal);
        }
        $renewal->cancel(
            $now,
            $this->em->find(AdminUser::class, $command->actingUserId) ?? throw new \LogicException('Only a logged-in staff member records a cancellation.'),
        );

        $this->tasks->openRenewalInvoiceOf($deal->id())?->complete($now);
        $reminder = $this->tasks->renewalOf($deal->id());
        if (null !== $reminder && !$reminder->isDone()) {
            $reminder->complete($now);
        }

        // One can be open already: of a cancelled term whose dates were emptied and typed anew.
        $downgrade = $this->tasks->openDowngradeOf($deal->id());
        if (null !== $downgrade) {
            $downgrade->moveDueTo($end, $now);

            return;
        }
        $this->em->persist(new Task(
            EntityId::generate(),
            $this->translator->trans('task.downgrade_title', [], 'crm', $this->locales->default()),
            $end,
            $this->assignees->among($deal->owner(), $deal->company()->owner()) ?? throw NoTaskAssignee::forDeal($deal->id()),
            null,
            deal: $deal,
            kind: TaskKind::Downgrade,
        ));
    }
}
