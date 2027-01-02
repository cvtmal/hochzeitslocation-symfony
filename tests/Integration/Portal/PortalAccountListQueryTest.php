<?php

declare(strict_types=1);

namespace App\Tests\Integration\Portal;

use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\PortalUserFactory;
use App\Factory\PortalVenueAccessFactory;
use App\Factory\SubmissionFactory;
use App\Factory\VenueFactory;
use App\Portal\Entity\EntryDraft;
use App\Portal\Entity\PortalUser;
use App\Portal\ReadModel\PortalAccountEntry;
use App\Portal\ReadModel\PortalAccountListQuery;
use App\Portal\ReadModel\PortalAccountRow;
use App\Portal\ValueObject\EntryScreen;
use App\Portal\ValueObject\PortalAccountFilter;
use App\Portal\ValueObject\PortalAccountState;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\Bundle\DoctrineBundle\Middleware\BacktraceDebugDataHolder;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

final class PortalAccountListQueryTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    public function test_every_state_is_found_by_its_filter(): void
    {
        PortalUserFactory::new()->unconfirmed()->create(['firstName' => 'unconfirmed']);
        PortalUserFactory::createOne(['firstName' => 'no_entry']);
        $this->draft(PortalUserFactory::createOne(['firstName' => 'started']));
        $this->location(PortalUserFactory::createOne(['firstName' => 'submitted']), SubmissionFactory::new()->submitted());
        $this->location(PortalUserFactory::createOne(['firstName' => 'rejected']), SubmissionFactory::new()->rejected());
        $this->location(PortalUserFactory::createOne(['firstName' => 'online']), SubmissionFactory::new()->accepted(), VenueStatus::Published);

        foreach (PortalAccountState::cases() as $state) {
            $rows = $this->rows(new PortalAccountFilter(state: $state));
            // `submit()` of the factory makes a person of its own, who has no entry.
            $rows = array_values(array_filter($rows, static fn (PortalAccountRow $row): bool => null !== PortalAccountState::tryFrom(explode(' ', $row->name)[0])));

            self::assertSame([$state->value], array_map(static fn (PortalAccountRow $row): string => explode(' ', $row->name)[0], $rows));
            self::assertSame([$state], array_map(static fn (PortalAccountEntry $entry): PortalAccountState => $entry->state, $rows[0]->entries));
        }
    }

    public function test_a_draft_shows_its_name_and_screen(): void
    {
        $user = PortalUserFactory::createOne();
        $this->draft($user, ['name' => 'Alte Mühle'], EntryScreen::Guests);

        self::assertEquals([new PortalAccountEntry(PortalAccountState::Started, name: 'Alte Mühle', screen: EntryScreen::Guests)], $this->entriesOf($user));
    }

    public function test_an_account_has_one_entry_per_location_and_matches_by_any_of_them(): void
    {
        $user = PortalUserFactory::createOne();
        $online = $this->location($user, status: VenueStatus::Published, name: 'Schloss');
        $started = $this->location($user, SubmissionFactory::new(), name: 'Mühle');
        $this->connection->update('portal_submissions', ['current_screen' => 'paket', 'requested_package' => 'premium'], ['venue_id' => $started->id()]);
        $submitted = $this->location($user, SubmissionFactory::new()->submitted(), name: 'Scheune');
        $this->connection->update('portal_submissions', ['current_screen' => 'uebersicht'], ['venue_id' => $submitted->id()]);

        $expected = [
            new PortalAccountEntry(PortalAccountState::Online, $online->number(), 'Schloss', package: Package::Free),
            new PortalAccountEntry(PortalAccountState::Started, $started->number(), 'Mühle', EntryScreen::Package, Package::Premium),
            new PortalAccountEntry(PortalAccountState::Submitted, $submitted->number(), 'Scheune', package: Package::Free),
        ];
        foreach ([null, PortalAccountState::Online, PortalAccountState::Started, PortalAccountState::Submitted] as $state) {
            self::assertEquals($expected, $this->entriesOf($user, new PortalAccountFilter(state: $state)));
        }
        self::assertNotContains($user->id(), $this->ids(new PortalAccountFilter(state: PortalAccountState::NoEntry)));
    }

    public function test_an_accepted_order_is_ordered_until_its_package_is_active(): void
    {
        $user = PortalUserFactory::createOne();
        $venue = $this->location($user, SubmissionFactory::new()->accepted(), VenueStatus::Published, 'Schloss');
        $deal = DealFactory::new()->inStage('won')->create([
            'company' => CompanyFactory::new()->withVenue($venue)->create(),
            'venue' => $venue,
            'package' => Package::Premium,
        ]);

        self::assertEquals(
            [new PortalAccountEntry(PortalAccountState::Online, $venue->number(), 'Schloss', package: Package::Premium, packageOrdered: true)],
            $this->entriesOf($user),
        );

        $this->connection->update('venues', ['package' => 'premium'], ['id' => $venue->id()]);
        $this->connection->update('crm_deals', ['contract_start_on' => '2027-01-01', 'contract_end_on' => '2028-01-01'], ['id' => $deal->id()]);

        self::assertEquals([new PortalAccountEntry(PortalAccountState::Online, $venue->number(), 'Schloss', package: Package::Premium)], $this->entriesOf($user));
    }

    public function test_a_wish_of_before_the_order_screen_is_only_requested(): void
    {
        $user = PortalUserFactory::createOne();
        $venue = $this->location($user, SubmissionFactory::new()->submitted());
        $this->connection->update('portal_submissions', ['requested_package' => 'premium'], ['venue_id' => $venue->id()]);
        self::assertFalse($this->entriesOf($user)[0]->packageOnlyRequested);

        $this->connection->update('portal_submissions', ['first_submitted_at' => null], ['venue_id' => $venue->id()]);

        self::assertTrue($this->entriesOf($user)[0]->packageOnlyRequested);
    }

    public function test_a_published_location_is_online_whatever_its_review_says(): void
    {
        $user = PortalUserFactory::createOne();
        $this->location($user, SubmissionFactory::new()->rejected(), VenueStatus::Published);

        self::assertSame(PortalAccountState::Online, $this->entriesOf($user)[0]->state);
    }

    public function test_a_claimed_location_without_a_review_counts_as_started(): void
    {
        $user = PortalUserFactory::createOne();
        $venue = $this->location($user, name: 'Seehaus');

        self::assertEquals([new PortalAccountEntry(PortalAccountState::Started, $venue->number(), 'Seehaus')], $this->entriesOf($user));
    }

    public function test_a_pending_access_is_no_location_of_the_account(): void
    {
        $user = PortalUserFactory::createOne();
        PortalVenueAccessFactory::createOne(['user' => $user]);

        self::assertEquals([new PortalAccountEntry(PortalAccountState::NoEntry)], $this->entriesOf($user));
    }

    public function test_an_unconfirmed_account_with_a_location_shows_both(): void
    {
        $user = PortalUserFactory::new()->unconfirmed()->create();
        $this->location($user, status: VenueStatus::Published);

        self::assertSame(
            [PortalAccountState::Unconfirmed, PortalAccountState::Online],
            array_map(static fn (PortalAccountEntry $entry): PortalAccountState => $entry->state, $this->entriesOf($user)),
        );
    }

    public function test_the_source_filter_finds_one_source_or_none(): void
    {
        $january = PortalUserFactory::createOne();
        $website = PortalUserFactory::createOne();
        $without = PortalUserFactory::createOne();
        $this->connection->update('portal_users', ['signup_source' => 'newsletter-januar', 'signup_package' => 'standard'], ['id' => $january->id()]);
        $this->connection->update('portal_users', ['signup_source' => 'fuer-locations'], ['id' => $website->id()]);

        self::assertSame(['fuer-locations', 'newsletter-januar'], $this->query()->sources());
        self::assertSame([$january->id()], $this->ids(new PortalAccountFilter(source: 'newsletter-januar')));
        self::assertSame([$without->id()], $this->ids(new PortalAccountFilter(source: PortalAccountFilter::WITHOUT_SOURCE)));
        self::assertSame([], $this->ids(new PortalAccountFilter(state: PortalAccountState::Online, source: 'newsletter-januar')));

        $row = $this->rows(new PortalAccountFilter(source: 'newsletter-januar'))[0];
        self::assertSame(['newsletter-januar', Package::Standard], [$row->source, $row->signupPackage]);
    }

    public function test_the_last_activity_is_the_newest_of_login_draft_and_location(): void
    {
        $registered = PortalUserFactory::createOne();
        $login = PortalUserFactory::createOne();
        $draft = PortalUserFactory::createOne();
        $venue = PortalUserFactory::createOne();
        $this->connection->executeStatement("UPDATE portal_users SET created_at = '2026-10-01 10:00:00+00'");
        $this->connection->update('portal_users', ['last_login_at' => '2026-10-03 10:00:00+00'], ['id' => $login->id()]);
        $this->draft($draft);
        $this->connection->executeStatement("UPDATE portal_entry_drafts SET updated_at = '2026-10-04 10:00:00+00'");
        $location = $this->location($venue);
        $this->connection->update('venues', ['updated_at' => '2026-10-02 10:00:00+00'], ['id' => $location->id()]);

        $rows = $this->rows();

        self::assertSame([$draft->id(), $login->id(), $venue->id(), $registered->id()], array_map(static fn (PortalAccountRow $row): string => $row->id, $rows));
        self::assertSame(['2026-10-04', '2026-10-03', '2026-10-02', '2026-10-01'], array_map(static fn (PortalAccountRow $row): string => $row->lastActivityAt->format('Y-m-d'), $rows));
    }

    public function test_a_full_page_takes_as_many_statements_as_one_account(): void
    {
        $this->location(PortalUserFactory::createOne());
        $one = $this->statementsOfOnePage(1);

        foreach (PortalUserFactory::createMany(PortalAccountListQuery::PER_PAGE - 1) as $user) {
            $this->draft($user);
        }

        self::assertSame($one, $this->statementsOfOnePage(PortalAccountListQuery::PER_PAGE));
    }

    private function statementsOfOnePage(int $expectedRows): int
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(BacktraceDebugDataHolder::class, $holder);
        $holder->reset();

        self::assertCount($expectedRows, $this->rows());

        return \count($holder->getData()['default'] ?? []);
    }

    private function location(PortalUser $user, ?SubmissionFactory $submission = null, VenueStatus $status = VenueStatus::Unpublished, string $name = 'Seehaus'): Venue
    {
        $venue = VenueFactory::createOne(['name' => $name, 'status' => $status]);
        PortalVenueAccessFactory::new()->active()->create(['user' => $user, 'venue' => $venue]);
        $submission?->create(['venue' => $venue]);

        return $venue;
    }

    /**
     * @param array<string, scalar> $answers
     */
    private function draft(PortalUser $user, array $answers = [], EntryScreen $screen = EntryScreen::Kind): void
    {
        $now = new \DateTimeImmutable();
        $draft = new EntryDraft($user, $now);
        $draft->save($answers, $screen, $now);
        $this->em->persist($draft);
        $this->em->flush();
    }

    /**
     * @return list<PortalAccountEntry>
     */
    private function entriesOf(PortalUser $user, PortalAccountFilter $filter = new PortalAccountFilter()): array
    {
        return array_find($this->rows($filter), static fn (PortalAccountRow $row): bool => $row->id === $user->id())->entries ?? [];
    }

    /**
     * @return list<string>
     */
    private function ids(PortalAccountFilter $filter): array
    {
        return array_map(static fn (PortalAccountRow $row): string => $row->id, $this->rows($filter));
    }

    /**
     * @return list<PortalAccountRow>
     */
    private function rows(PortalAccountFilter $filter = new PortalAccountFilter()): array
    {
        return $this->query()->search($filter, 1)->rows;
    }

    private function query(): PortalAccountListQuery
    {
        $query = self::getContainer()->get(PortalAccountListQuery::class);
        self::assertInstanceOf(PortalAccountListQuery::class, $query);

        return $query;
    }
}
