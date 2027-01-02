<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\Entity\Deal;
use App\Crm\ReadModel\CompanyRecordContact;
use App\Crm\ReadModel\RenewalNoticeDraft;
use App\Crm\ReadModel\RenewalNoticeDraftQuery;
use App\Crm\ValueObject\MergeFields;
use App\Factory\ContactFactory;
use App\Factory\DealFactory;
use App\Factory\RenewalFactory;
use App\Factory\VenueFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\ValueObject\Package;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * What «Hinweis senden» is filled with (#127), above all the price of the next term (D-086).
 */
final class RenewalNoticeDraftQueryTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;

    public function test_it_has_the_term_the_eintrag_the_reachable_contacts_and_the_template(): void
    {
        $venue = VenueFactory::createOne();
        $deal = $this->deal(['venue' => $venue, 'contractStartOn' => new \DateTimeImmutable('2026-02-16')]);
        $contact = ContactFactory::createOne(['company' => $deal->company(), 'firstName' => 'Nina', 'lastName' => 'Keller', 'email' => 'nina@hochzeitswerk.example']);
        ContactFactory::createOne(['company' => $deal->company(), 'email' => null]);

        $draft = $this->draft($deal);

        self::assertSame([$deal->id(), $deal->company()->name(), $venue->name()], [$draft->dealId, $draft->locationName, $draft->venueName]);
        self::assertEquals([new \DateTimeImmutable('2026-02-16'), new \DateTimeImmutable('2027-02-15')], [$draft->contractStartOn, $draft->contractEndOn]);
        self::assertEquals([new CompanyRecordContact($contact->id(), 'Nina', 'Keller', null, 'nina@hochzeitswerk.example')], $draft->contacts);
        self::assertStringContainsString('{venue.name}', $draft->subject);
        foreach (MergeFields::RENEWAL_TOKENS as $token) {
            self::assertStringContainsString($token, $draft->body);
        }
    }

    public function test_the_price_is_the_deals_until_a_notice_named_another(): void
    {
        self::assertSame(120000, $this->draft($this->deal())->amountRappen);
        self::assertNull($this->draft($this->deal(['amountRappen' => null]))->amountRappen);
    }

    /**
     * The founding offer halves the first year only (#131).
     */
    public function test_after_a_founding_year_the_price_is_the_regular_one(): void
    {
        self::assertSame(65000, $this->draft($this->deal(['package' => Package::Premium, 'amountRappen' => 32500]))->amountRappen);
        self::assertSame(50000, $this->draft($this->deal(['package' => Package::Premium, 'amountRappen' => 50000]))->amountRappen);
        self::assertSame(32500, $this->draft($this->deal(['package' => null, 'amountRappen' => 32500]))->amountRappen);

        $noticed = $this->deal(['package' => Package::Premium, 'amountRappen' => 32500]);
        $this->noticed($noticed, '2027-02-15', 32500);
        self::assertSame(32500, $this->draft($noticed)->amountRappen, 'A price that staff wrote into a notice stays.');
    }

    public function test_the_price_is_that_of_the_newest_earlier_notice(): void
    {
        $deal = $this->deal();
        $this->noticed($deal, '2026-02-15', 150000);
        $this->noticed($deal, '2025-02-15', 130000);
        RenewalFactory::createOne(['deal' => $deal, 'contractEndOn' => new \DateTimeImmutable('2026-08-15')]);
        $this->noticed($this->deal(), '2026-12-15', 990000);

        self::assertSame(150000, $this->draft($deal)->amountRappen, 'A row without a notice and another deal name no price.');
    }

    public function test_the_notice_of_the_running_term_comes_before_an_earlier_one(): void
    {
        $deal = $this->deal();
        $this->noticed($deal, '2026-02-15', 130000);
        $this->noticed($deal, '2027-02-15', 150000);
        $this->noticed($deal, '2028-02-15', 170000);

        self::assertSame(150000, $this->draft($deal)->amountRappen, 'The notice of a later end, left by a corrected term, does not count.');
    }

    public function test_without_a_contract_end_or_a_deal_there_is_no_draft(): void
    {
        self::assertNull($this->query()->forDeal($this->deal(['contractEndOn' => null])->id()));
        self::assertNull($this->query()->forDeal(EntityId::generate()));
        self::assertNull($this->query()->forDeal('nope'));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function deal(array $attributes = []): Deal
    {
        return DealFactory::new()->inStage('won')->create($attributes + ['contractEndOn' => new \DateTimeImmutable('2027-02-15'), 'amountRappen' => 120000]);
    }

    private function noticed(Deal $deal, string $end, int $amount): void
    {
        RenewalFactory::new()->noticed($amount)->create(['deal' => $deal, 'contractEndOn' => new \DateTimeImmutable($end)]);
    }

    private function draft(Deal $deal): RenewalNoticeDraft
    {
        $draft = $this->query()->forDeal($deal->id());
        self::assertInstanceOf(RenewalNoticeDraft::class, $draft);

        return $draft;
    }

    private function query(): RenewalNoticeDraftQuery
    {
        return new RenewalNoticeDraftQuery($this->connection);
    }
}
