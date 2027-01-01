<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Admin\Entity\AdminUser;
use App\Crm\Command\SendCrmEmail;
use App\Crm\Command\SendRenewalNotice;
use App\Crm\Entity\Contact;
use App\Crm\Entity\Deal;
use App\Crm\Entity\Renewal;
use App\Crm\Entity\Task;
use App\Crm\Exception\ContactOfAnotherCompany;
use App\Crm\Exception\DealNotRenewable;
use App\Crm\Exception\NoEmailAddress;
use App\Crm\Exception\NoTaskAssignee;
use App\Crm\Exception\StaleProperty;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\ContactRepository;
use App\Crm\Repository\DealRepository;
use App\Crm\Repository\RenewalRepository;
use App\Crm\Repository\TaskRepository;
use App\Crm\TaskAssignee;
use App\Crm\ValueObject\EmailStatus;
use App\Crm\ValueObject\MergeFields;
use App\Crm\ValueObject\RecordKind;
use App\Crm\ValueObject\RenewalWindow;
use App\Crm\ValueObject\TaskKind;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Translation\EnabledLocale;
use App\Shared\Uid\EntityId;
use App\Shared\ValueObject\Chf;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sends the notice of a contract's renewal and keeps what it said (S41). Locks and mail as `SendDealOfferHandler`: a
 * failed mail changes nothing but the timeline.
 *
 * The first notice of a term writes the admin's task to invoice the next one. Sent again, it puts the new price on the
 * open task, and a task that is ticked off stays so. Whatever can refuse does so before the mail, which no rollback
 * takes back; that includes a missing admin for the task.
 */
final class SendRenewalNoticeHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly ContactRepository $contacts,
        private readonly RenewalRepository $renewals,
        private readonly TaskRepository $tasks,
        private readonly TaskAssignee $assignees,
        private readonly MessageBusInterface $commandBus,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        private readonly EnabledLocale $locales,
    ) {
    }

    public function __invoke(SendRenewalNotice $command): EmailStatus
    {
        $companyId = $this->deals->companyIdOf($command->dealId);
        $this->companies->lock($companyId);
        $deal = $this->deals->lock($command->dealId);
        $now = $this->clock->now();

        $end = $this->endingSoon($deal, $now);
        if ($command->expectedEndOn?->format('Y-m-d') !== $end->format('Y-m-d')) {
            throw StaleProperty::forField('contract_term');
        }
        [$contact, $address] = $this->recipient($command->contactId, $companyId);

        $renewal = $this->renewals->of($deal->id(), $end);
        $task = $this->tasks->openRenewalInvoiceOf($deal->id());
        $assignee = null === $task && null === $renewal?->noticeSentAt()
            ? $this->assignees->among() ?? throw NoTaskAssignee::forDeal($deal->id()) : null;

        $price = Chf::display($command->amountRappen);
        $status = $this->commandBus->dispatch(new SendCrmEmail(
            EntityId::generate(),
            RecordKind::Deal,
            $deal->id(),
            $contact->id(),
            null,
            MergeFields::renewalAtSending($command->subject, $contact->firstName(), $price),
            MergeFields::renewalAtSending($command->body, $contact->firstName(), $price),
            $command->actingUserId,
        ))->last(HandledStamp::class)?->getResult();
        if (EmailStatus::Sent !== $status) {
            return EmailStatus::Failed;
        }

        if (null === $renewal) {
            $renewal = new Renewal($command->id, $deal, $end);
            $this->renewals->add($renewal);
        }
        $renewal->recordNotice(
            $now,
            $this->em->find(AdminUser::class, $command->actingUserId) ?? throw new \LogicException('Only a logged-in staff member sends.'),
            $contact->fullName(),
            $address,
            $command->amountRappen,
        );

        $title = $this->translator->trans('task.renewal_invoice_title', ['price' => $price], 'crm', $this->locales->default());
        $dueOn = RenewalWindow::taskDueOn($end, $now);
        if (null !== $task) {
            $task->rename($title, $now);
            $task->moveDueTo($dueOn, $now);
        } elseif (null !== $assignee) {
            $this->em->persist(new Task(EntityId::generate(), $title, $dueOn, $assignee, null, deal: $deal, kind: TaskKind::RenewalInvoice));
        }

        return $status;
    }

    private function endingSoon(Deal $deal, \DateTimeImmutable $now): \DateTimeImmutable
    {
        $end = $deal->contractEndOn();
        if (!$deal->stage()->isWon() || null === $end) {
            throw DealNotRenewable::noRunningContract($deal->id());
        }
        if (!RenewalWindow::at($now)->contains($end)) {
            throw DealNotRenewable::outsideWindow($deal->id());
        }
        if ($this->deals->isRenewed($deal->id())) {
            throw DealNotRenewable::alreadyRenewed($deal->id());
        }

        return $end;
    }

    /**
     * @return array{Contact, string}
     */
    private function recipient(string $contactId, string $companyId): array
    {
        $contact = $this->contacts->lock($contactId);
        if ($contact->company()->id() !== $companyId) {
            throw ContactOfAnotherCompany::forContact($contactId);
        }

        return [$contact, $contact->email() ?? throw NoEmailAddress::forContact($contactId)];
    }
}
