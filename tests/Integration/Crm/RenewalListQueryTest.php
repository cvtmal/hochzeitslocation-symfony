<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\Entity\Deal;
use App\Crm\ReadModel\RenewalListRow;
use App\Crm\ReadModel\RenewalsQuery;
use App\Factory\ContactFactory;
use App\Factory\DealFactory;
use App\Factory\RenewalFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\ValueObject\Package;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

/**
 * The list behind «Verlängerungen» (#127, S41): which contracts are on it, in which order, and whose notice a row shows.
 */
final class RenewalListQueryTest extends KernelTestCase
{
    use BuildsContracts;
    use ClockSensitiveTrait;
    use Factories;
    use RollsBackDatabase;

    public function test_it_lists_the_contracts_that_end_from_today_through_day_60_soonest_first(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $last = $this->ending('2027-03-02');
        $first = $this->ending('2027-01-01');
        $this->ending('2027-03-03');
        $this->ending('2026-12-31');
        $this->ending('2027-02-01', 'offer');
        $this->ending('2027-02-01', 'lost');
        DealFactory::createOne(['renewedFrom' => $this->ending('2027-02-01')]);

        self::assertSame([$first->id(), $last->id()], array_map(static fn (RenewalListRow $row): string => $row->dealId, $this->renewals()->all()));
    }

    public function test_a_row_names_the_deal_its_deadline_and_the_notice(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $deal = $this->ending('2027-02-15', 'won', ['name' => 'Premium 2026']);
        ContactFactory::createOne(['company' => $deal->company()]);
        RenewalFactory::new()->noticed(recipientName: 'Nina Keller')->create(['deal' => $deal, 'contractEndOn' => $deal->contractEndOn()]);

        self::assertEquals([new RenewalListRow(
            $deal->id(),
            'Premium 2026',
            $deal->company()->id(),
            $deal->company()->name(),
            Package::Premium,
            new \DateTimeImmutable('2027-02-15'),
            new \DateTimeImmutable('2027-01-16'),
            new \DateTimeImmutable('2027-01-01 10:00:00 UTC'),
            'Nina Keller',
            true,
            null,
            true,
        )], $this->renewals()->all());
    }

    public function test_the_notice_of_an_earlier_term_and_a_contact_without_an_address_do_not_count(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $deal = $this->ending('2027-02-15');
        ContactFactory::createOne(['company' => $deal->company(), 'email' => null]);
        ContactFactory::createOne();
        RenewalFactory::new()->noticed()->create(['deal' => $deal, 'contractEndOn' => new \DateTimeImmutable('2026-02-15')]);

        $rows = $this->renewals()->all();

        self::assertCount(1, $rows);
        self::assertNull($rows[0]->noticeSentAt);
        self::assertNull($rows[0]->noticeRecipientName);
        self::assertFalse($rows[0]->hasRecipient);
    }

    public function test_a_cancelled_term_stays_listed_with_its_day_and_an_earlier_one_does_not_count(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $cancelled = $this->ending('2027-02-15');
        RenewalFactory::new()->cancelled()->create(['deal' => $cancelled, 'contractEndOn' => $cancelled->contractEndOn()]);
        $running = $this->ending('2027-02-16');
        RenewalFactory::new()->cancelled()->create(['deal' => $running, 'contractEndOn' => new \DateTimeImmutable('2026-02-16')]);

        $rows = $this->renewals()->all();

        self::assertSame([$cancelled->id(), $running->id()], array_column($rows, 'dealId'));
        self::assertEquals([new \DateTimeImmutable('2027-01-01 10:00:00 UTC'), null], array_column($rows, 'cancelledAt'));
    }

    public function test_a_contract_whose_eintrag_has_another_package_is_listed_but_gets_no_task(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $ending = $this->contract(null, '2027-02-15', onVenue: Package::Free);
        $renewing = $this->ending('2027-02-16');

        $rows = $this->renewals()->all();

        self::assertSame([$ending->id(), $renewing->id()], array_column($rows, 'dealId'));
        self::assertSame([false, true], array_column($rows, 'renews'));
        self::assertSame([$renewing->id()], $this->renewals()->withoutTask());
    }

    public function test_the_later_of_two_won_contracts_on_one_eintrag_replaces_the_older(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $older = $this->ending('2027-01-20');
        $sameEintrag = ['company' => $older->company(), 'venue' => $older->venue()];
        $later = $this->ending('2027-02-15', 'won', $sameEintrag);
        $this->ending('2028-02-15', 'offer', $sameEintrag);
        $this->ending('2028-02-15', 'lost', $sameEintrag);

        self::assertSame([$later->id()], array_column($this->renewals()->all(), 'dealId'));
        self::assertSame([$later->id()], $this->renewals()->withoutTask());
    }

    public function test_a_later_contract_whose_package_the_eintrag_does_not_carry_replaces_nothing(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $premium = $this->ending('2027-01-20');
        $standard = $this->ending('2027-02-15', 'won', ['company' => $premium->company(), 'venue' => $premium->venue(), 'package' => Package::Standard]);

        $rows = $this->renewals()->all();

        self::assertSame([$premium->id(), $standard->id()], array_column($rows, 'dealId'));
        self::assertSame([true, false], array_column($rows, 'renews'));
        self::assertSame([$premium->id()], $this->renewals()->withoutTask());
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function ending(string $on, string $stage = 'won', array $attributes = []): Deal
    {
        return $this->contract(null, $on, $attributes, $stage);
    }

    private function renewals(): RenewalsQuery
    {
        $query = self::getContainer()->get(RenewalsQuery::class);
        self::assertInstanceOf(RenewalsQuery::class, $query);

        return $query;
    }
}
