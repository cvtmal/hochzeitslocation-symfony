<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Admin\Entity\AdminUser;
use App\Crm\Command\SendCrmEmail;
use App\Crm\Command\SendDealOffer;
use App\Crm\DealStageMove;
use App\Crm\Entity\Contact;
use App\Crm\Entity\Deal;
use App\Crm\Entity\DealOffer;
use App\Crm\Entity\DealStage;
use App\Crm\Exception\ContactOfAnotherCompany;
use App\Crm\Exception\DealOfferIncomplete;
use App\Crm\Exception\NoEmailAddress;
use App\Crm\Exception\OfferForLostDeal;
use App\Crm\Exception\OfferLinkMissing;
use App\Crm\Exception\StaleProperty;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\ContactRepository;
use App\Crm\Repository\DealOfferRepository;
use App\Crm\Repository\DealRepository;
use App\Crm\Repository\DealStageRepository;
use App\Crm\ValueObject\EmailStatus;
use App\Crm\ValueObject\MergeFields;
use App\Crm\ValueObject\OfferGap;
use App\Crm\ValueObject\OfferToken;
use App\Crm\ValueObject\RecordKind;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Uid\EntityId;
use App\Venues\ValueObject\Package;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Sends an offer and keeps what it said (S38). Locks: company, deal, contact, as `SendCrmEmailHandler` takes them again.
 * The mail goes through that handler, dispatched unstamped like `ActivateDealPackageHandler`'s, so both commit together.
 *
 * A failed mail changes nothing but the timeline (D2): the venue still holds the earlier link, so that one stays open.
 * Once the mail is out the earlier offer is replaced and a deal before «Angebot gesendet» moves there; a later phase
 * stays (D7). The accepted cost is `SendCrmEmailHandler`'s: a commit that fails after SMTP took the mail leaves a mail
 * with a dead link and a 500, and staff send again.
 */
final class SendDealOfferHandler implements CommandHandlerInterface
{
    private const string STAGE_OFFER = 'offer';

    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly ContactRepository $contacts,
        private readonly DealOfferRepository $offers,
        private readonly DealStageRepository $stages,
        private readonly DealStageMove $stageMove,
        private readonly MessageBusInterface $commandBus,
        private readonly UrlGeneratorInterface $urls,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(SendDealOffer $command): EmailStatus
    {
        $companyId = $this->deals->companyIdOf($command->dealId);
        $this->companies->lock($companyId);
        $deal = $this->deals->lock($command->dealId);
        if ($deal->stage()->isLost()) {
            throw OfferForLostDeal::forDeal($deal->id());
        }
        [$package, $amount] = $this->offered($deal);
        [$contact, $address] = $this->recipient($command->contactId, $companyId);
        if ($command->expectedPackage !== $package) {
            throw StaleProperty::forField('package');
        }
        if ($command->expectedAmountRappen !== $amount) {
            throw StaleProperty::forField('amount');
        }
        if (!str_contains($command->body, MergeFields::OFFER_LINK)) {
            throw OfferLinkMissing::forDeal($deal->id());
        }

        $token = OfferToken::generate();
        $status = $this->commandBus->dispatch(new SendCrmEmail(
            EntityId::generate(),
            RecordKind::Deal,
            $deal->id(),
            $contact->id(),
            null,
            strtr($command->subject, [MergeFields::FIRST_NAME => (string) $contact->firstName()]),
            MergeFields::atSending(
                $command->body,
                $contact->firstName(),
                $this->urls->generate('crm_offer', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL),
            ),
            $command->actingUserId,
        ))->last(HandledStamp::class)?->getResult();
        if (EmailStatus::Sent !== $status) {
            return EmailStatus::Failed;
        }

        $now = $this->clock->now();
        $this->offers->openOf($deal->id())?->replace($now);
        // Doctrine inserts before it updates, and uk_crm_deal_offers_open would refuse the new row beside the open one.
        $this->em->flush();
        $this->offers->add(new DealOffer(
            $command->id,
            $deal,
            $token,
            $package,
            $amount,
            $contact->fullName(),
            $address,
            $now,
            $this->em->find(AdminUser::class, $command->actingUserId) ?? throw new \LogicException('Only a logged-in staff member sends.'),
        ));
        if (\in_array($deal->stage()->code(), [DealStage::NEW, DealStage::CONTACTED], true)) {
            $this->stageMove->move($deal, $this->stages->get(self::STAGE_OFFER), null, $command->actingUserId, $now);
        }

        return $status;
    }

    /**
     * @return array{Package, int}
     */
    private function offered(Deal $deal): array
    {
        $package = $deal->package();
        $amount = $deal->amountRappen();
        if (null !== $package && null !== $amount) {
            return [$package, $amount];
        }

        throw DealOfferIncomplete::forDeal($deal->id(), match (true) {
            null !== $package => [OfferGap::Price], null !== $amount => [OfferGap::Package], default => [OfferGap::Package, OfferGap::Price],
        });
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
