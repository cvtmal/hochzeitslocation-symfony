<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\Entity\Deal;
use App\Crm\ReadModel\CompanyRecordContact;
use App\Crm\ReadModel\DealOfferDraft;
use App\Crm\ReadModel\DealOfferDraftQuery;
use App\Crm\ReadModel\DealOfferQuery;
use App\Crm\ReadModel\DealOfferRow;
use App\Crm\ReadModel\PublicOfferQuery;
use App\Crm\ValueObject\OfferGap;
use App\Crm\ValueObject\OfferState;
use App\Factory\AdminUserFactory;
use App\Factory\ContactFactory;
use App\Factory\DealFactory;
use App\Factory\DealOfferFactory;
use App\Factory\VenueFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\ValueObject\Package;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

/**
 * The three reads of an offer: the deal's list, what a new one is filled with, and the page behind a link.
 */
final class DealOfferQueryTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use RollsBackDatabase;

    private const string NOW = '2027-01-01 12:00:00+00';

    public function test_the_offers_come_newest_first_with_their_state(): void
    {
        $deal = DealFactory::createOne();
        $sender = AdminUserFactory::createOne();
        $at = static fn (string $sent): array => ['deal' => $deal, 'sentBy' => $sender, 'sentAt' => new \DateTimeImmutable($sent)];
        DealOfferFactory::new($at('2026-01-01 10:00:00+00'))->replaced()->create();
        self::mockTime('2026-01-03 10:00:00 UTC');
        DealOfferFactory::new($at('2026-01-02 10:00:00+00'))->replaced()->confirmed(['remark' => 'Danke!', 'invoice_town' => 'Thun'])->create();
        DealOfferFactory::createOne($at('2026-12-31 10:00:00+00'));
        DealOfferFactory::createOne(['sentAt' => new \DateTimeImmutable('2026-12-30')]);

        $rows = $this->offers()->ofDeal($deal->id(), new \DateTimeImmutable(self::NOW));

        self::assertSame([OfferState::Open, OfferState::Confirmed, OfferState::Replaced], array_map(static fn (DealOfferRow $row): OfferState => $row->state, $rows));
        self::assertEquals(new DealOfferRow(
            Package::Premium,
            120000,
            'Laura Meier',
            'laura@seeblick.example',
            $sender->displayName(),
            new \DateTimeImmutable('2026-12-31 10:00:00+00'),
            new \DateTimeImmutable('2027-06-29 10:00:00+00'),
            OfferState::Open,
            null,
            [],
        ), $rows[0]);
        self::assertEquals(new \DateTimeImmutable('2026-01-03 10:00:00+00'), $rows[1]->confirmedAt);
        self::assertEquals(['remark' => 'Danke!', 'invoice_town' => 'Thun'], $rows[1]->confirmation);
    }

    public function test_an_offer_expires_on_the_second_and_a_confirmed_one_never(): void
    {
        $sent = ['sentAt' => new \DateTimeImmutable('2026-07-05 12:00:00+00')];
        $open = DealOfferFactory::createOne($sent)->deal()->id();
        $confirmed = DealOfferFactory::new($sent)->confirmed()->create()->deal()->id();
        $state = fn (string $dealId, string $now): OfferState => $this->offers()->ofDeal($dealId, new \DateTimeImmutable($now))[0]->state;

        self::assertSame(OfferState::Open, $state($open, '2027-01-01 11:59:59+00'));
        self::assertSame(OfferState::Expired, $state($open, self::NOW));
        self::assertSame(OfferState::Confirmed, $state($confirmed, self::NOW));
    }

    public function test_a_draft_names_every_gap(): void
    {
        $deal = DealFactory::createOne();
        ContactFactory::createOne(['company' => $deal->company(), 'email' => null]);

        $draft = $this->draft($deal);

        self::assertSame([OfferGap::Package, OfferGap::Price, OfferGap::Contact], $draft->gaps());
        self::assertFalse($draft->isSendable());
        self::assertSame($deal->company()->name(), $draft->venueName, 'Without an Eintrag the Location names itself.');
    }

    public function test_a_complete_draft_has_the_eintrag_the_reachable_contacts_and_the_template(): void
    {
        $venue = VenueFactory::createOne();
        $deal = $this->complete(DealFactory::createOne(['venue' => $venue]));
        $contact = ContactFactory::createOne(['company' => $deal->company(), 'firstName' => null, 'lastName' => 'Meier', 'email' => 'laura@seeblick.example']);
        ContactFactory::createOne(['company' => $deal->company(), 'email' => null]);
        ContactFactory::createOne();

        $draft = $this->draft($deal);

        self::assertTrue($draft->isSendable());
        self::assertSame([Package::Premium, 120000, $venue->name(), $deal->company()->name()], [$draft->package, $draft->amountRappen, $draft->venueName, $draft->locationName]);
        self::assertEquals([new CompanyRecordContact($contact->id(), null, 'Meier', null, 'laura@seeblick.example')], $draft->contacts);
        self::assertStringContainsString('{venue.name}', $draft->subject);
        self::assertStringContainsString('({offer.link})', $draft->body);
    }

    public function test_a_lost_deal_is_not_sendable_and_an_unknown_one_has_no_draft(): void
    {
        $deal = $this->complete(DealFactory::new()->inStage('lost')->create());
        ContactFactory::createOne(['company' => $deal->company()]);

        $draft = $this->draft($deal);

        self::assertTrue($draft->lost);
        self::assertSame([], $draft->gaps());
        self::assertFalse($draft->isSendable());
        self::assertNull($this->drafts()->forDeal(EntityId::generate()));
        self::assertNull($this->drafts()->forDeal('kaputt'));
    }

    public function test_a_link_shows_the_offer_as_it_was_sent(): void
    {
        $deal = DealFactory::createOne();
        $deal->changePackage(Package::Standard);
        $deal->changeAmount(1);
        $offer = DealOfferFactory::createOne(['deal' => $deal, 'sentAt' => new \DateTimeImmutable('2026-07-05 12:00:00+00')]);

        $page = $this->pages()->byToken($offer->token(), new \DateTimeImmutable('2027-01-01 11:59:59+00'));

        self::assertNotNull($page);
        self::assertSame([$deal->company()->name(), Package::Premium, 120000], [$page->venueName, $page->package, $page->amountRappen]);
        self::assertEquals(new \DateTimeImmutable(self::NOW), $page->expiresAt);
        self::assertSame([$offer->id(), false], [$page->id, $page->confirmed]);
        self::assertNull($this->pages()->byToken($offer->token(), new \DateTimeImmutable(self::NOW)), 'Expired.');
    }

    public function test_the_link_of_a_confirmed_offer_does_not_expire(): void
    {
        $offer = DealOfferFactory::new(['sentAt' => new \DateTimeImmutable('2026-01-01 12:00:00+00')])->confirmed()->create();

        self::assertTrue($this->pages()->byToken($offer->token(), new \DateTimeImmutable(self::NOW))?->confirmed);
    }

    public function test_every_dead_link_answers_null(): void
    {
        $now = new \DateTimeImmutable();
        $replaced = DealOfferFactory::new()->replaced()->create();
        $lost = DealOfferFactory::createOne(['deal' => DealFactory::new()->inStage('lost')]);

        $confirmedReplaced = DealOfferFactory::new()->confirmed()->replaced()->create();
        $confirmedLost = DealOfferFactory::new(['deal' => DealFactory::new()->inStage('lost')])->confirmed()->create();

        foreach ([$replaced->token(), $lost->token(), $confirmedReplaced->token(), $confirmedLost->token(), str_repeat('a', 43), 'kurz', "\xFF"] as $token) {
            self::assertNull($this->pages()->byToken($token, $now));
        }
    }

    private function complete(Deal $deal): Deal
    {
        $deal->changePackage(Package::Premium);
        $deal->changeAmount(120000);
        $this->em->flush();

        return $deal;
    }

    private function draft(Deal $deal): DealOfferDraft
    {
        $draft = $this->drafts()->forDeal($deal->id());
        self::assertNotNull($draft);

        return $draft;
    }

    private function offers(): DealOfferQuery
    {
        return new DealOfferQuery($this->connection);
    }

    private function drafts(): DealOfferDraftQuery
    {
        return new DealOfferDraftQuery($this->connection);
    }

    private function pages(): PublicOfferQuery
    {
        return new PublicOfferQuery($this->connection);
    }
}
