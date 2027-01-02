<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Admin\Command\NotifyUser;
use App\Admin\Entity\AdminUser;
use App\Admin\Repository\AdminUserRepository;
use App\Crm\Command\ConfirmDealOffer;
use App\Crm\Command\WinDeal;
use App\Crm\Entity\Activity;
use App\Crm\Entity\ActivityCompany;
use App\Crm\Entity\ActivityDeal;
use App\Crm\Entity\ActivityType;
use App\Crm\Entity\DealOffer;
use App\Crm\Entity\Task;
use App\Crm\Exception\OfferNotValid;
use App\Crm\NotifyEverybody;
use App\Crm\OfferConfirmationFields;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\DealOfferRepository;
use App\Crm\Repository\DealRepository;
use App\Crm\TaskAssignee;
use App\Crm\ValueObject\OfferConfirmationNotice;
use App\Crm\ValueObject\TaskDueDate;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Translation\EnabledLocale;
use App\Shared\Uid\EntityId;
use App\Shared\ValueObject\Chf;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Stores the answers, wins the deal and tells its sales person, or everybody when it has none, by task and
 * notification, in one commit (S38, S40). The answer is what the mail needs, for the caller to send after that commit,
 * or null when the offer was confirmed before.
 *
 * Locks: company then deal (D11), and the offer is loaded after them. The deal's lock is what makes the second of two
 * taps see the first; no index stops a second task. A deal won by hand keeps its package and price, and still gets the
 * entry, the task and the notification.
 *
 * It changes neither the deal nor the company: `WinDealHandler`, dispatched unstamped so that both commit together,
 * locks them again, which re-reads the rows and would drop a change not yet written.
 */
final class ConfirmDealOfferHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly DealOfferRepository $offers,
        private readonly TaskAssignee $assignees,
        private readonly AdminUserRepository $users,
        private readonly NotifyEverybody $notifyEverybody,
        private readonly OfferConfirmationFields $fields,
        private readonly MessageBusInterface $commandBus,
        private readonly UrlGeneratorInterface $urls,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        private readonly EnabledLocale $locales,
    ) {
    }

    public function __invoke(ConfirmDealOffer $command): ?OfferConfirmationNotice
    {
        $dealId = $this->offers->dealIdOf($command->offerId) ?? throw OfferNotValid::forOffer($command->offerId);
        $this->companies->lock($this->deals->companyIdOf($dealId));
        $deal = $this->deals->lock($dealId);
        $offer = $this->offers->find($command->offerId) ?? throw OfferNotValid::forOffer($command->offerId);

        if (null !== $offer->confirmedAt()) {
            return null;
        }
        $now = $this->clock->now();
        if (null !== $offer->replacedAt() || $offer->expiresAt() <= $now || $deal->stage()->isLost()) {
            throw OfferNotValid::forOffer($offer->id());
        }
        $company = $deal->company();
        $sales = $this->assignees->ofDeal($deal);

        $offer->confirm($command->answers, $now);

        $activity = new Activity(
            EntityId::generate(),
            $this->em->getReference(ActivityType::class, ActivityType::OFFER_CONFIRMED) ?? throw new \LogicException('ActivityType has no subclass, so a reference always resolves.'),
            $now,
            null,
            null,
            $this->body($offer, $command->answers),
        );
        $this->em->persist($activity);
        $this->em->persist(new ActivityDeal($activity, $deal));
        $this->em->persist(new ActivityCompany($activity, $company));

        if (!$deal->stage()->isWon()) {
            $this->commandBus->dispatch(new WinDeal($deal->id(), $offer->package(), $offer->amountRappen(), $deal->stage()->code(), null));
        }

        $this->em->persist(new Task(
            EntityId::generate(),
            $this->text('task.offer_confirmed_title'),
            new \DateTimeImmutable(TaskDueDate::today($now)),
            $sales,
            null,
            deal: $deal,
        ));
        // A path: chk_admin_notifications_path refuses an absolute address.
        $path = $this->urls->generate('admin_crm_deals_show', ['id' => $deal->id()]);
        $line = $this->text('offer.notification', ['company' => $company->name()]);
        if (null === $sales) {
            ($this->notifyEverybody)($line, $path);
        } else {
            $this->commandBus->dispatch(new NotifyUser($sales->id(), $line, $path));
        }

        return new OfferConfirmationNotice($deal->id(), $company->name(), array_map(
            static fn (AdminUser $user): string => $user->email(),
            null === $sales ? $this->users->active() : [$sales],
        ));
    }

    /**
     * The offer, then one line per answer in the order of the fields; the stored JSON keeps no order.
     *
     * @param array<string, string> $answers
     */
    private function body(DealOffer $offer, array $answers): string
    {
        $lines = [$this->text('activity.offer_confirmed.offer', [
            'package' => $offer->package()->trans($this->translator, $this->locales->default()),
            'price' => Chf::display($offer->amountRappen()),
        ])];
        foreach ($this->fields->all() as $field) {
            if (isset($answers[$field->key()])) {
                $lines[] = $this->text($field->labelKey()).': '.$answers[$field->key()];
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function text(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'crm', $this->locales->default());
    }
}
