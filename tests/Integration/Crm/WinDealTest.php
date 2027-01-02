<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Admin\ValueObject\AdminRole;
use App\Crm\Command\MoveDealStage;
use App\Crm\Command\WinDeal;
use App\Crm\Entity\ActivityType;
use App\Crm\Exception\DealNotFound;
use App\Crm\Exception\PackageNotForSale;
use App\Crm\Exception\StaleProperty;
use App\Crm\ValueObject\LostReason;
use App\Crm\ValueObject\TaskKind;
use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\TaskFactory;
use App\Factory\VenueFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

/**
 * R-122 through command.bus: package, price and the move to won in one step, one task «Rechnung stellen» for an admin,
 * or for everybody on a deal without an owner, and never a second one beside it, and an untouched Eintrag.
 */
final class WinDealTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use DispatchesCrmCommands;
    use Factories;
    use RollsBackDatabase;

    /**
     * @return iterable<string, array{string}>
     */
    public static function phases(): iterable
    {
        foreach (['new', 'contacted', 'offer', 'lost'] as $phase) {
            yield $phase => [$phase];
        }
    }

    #[DataProvider('phases')]
    public function test_a_deal_is_won_from_every_phase(string $from): void
    {
        $company = CompanyFactory::createOne();
        $deal = DealFactory::new()->inStage($from, new \DateTimeImmutable('2026-05-01 08:00:00 UTC'))->create(['company' => $company, 'package' => Package::Standard, 'amountRappen' => 90000]);
        self::mockTime('2026-12-01 09:30:00 UTC');

        $this->dispatch(new WinDeal($deal->id(), Package::Premium, 240000, $from, $this->admin()));

        self::assertSame(
            [
                'stage_code' => 'won',
                'package' => 'premium',
                'amount_rappen' => 240000,
                'lost_reason' => null,
                'closed_at' => '2026-12-01 09:30',
                'stage_entered_at' => '2026-12-01 09:30',
            ],
            $this->connection->fetchAssociative("SELECT stage_code, package, amount_rappen, lost_reason, to_char(closed_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') AS closed_at, to_char(stage_entered_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') AS stage_entered_at FROM crm_deals WHERE id = ?", [$deal->id()]),
        );
        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_activities a JOIN crm_activity_deals l ON l.activity_id = a.id WHERE l.deal_id = ? AND a.type_code = ?', $deal->id(), ActivityType::DEAL_STAGE_CHANGED));
        self::assertSame('customer', $this->connection->fetchOne('SELECT stage FROM crm_companies WHERE id = ?', [$company->id()]));
    }

    public function test_a_deal_started_without_a_package_is_named_after_the_sold_one(): void
    {
        $generated = DealFactory::createOne(['name' => 'Deal 2026', 'nameGenerated' => true])->id();
        $typed = DealFactory::createOne(['name' => 'Sommeraktion'])->id();
        $this->connection->executeStatement("UPDATE crm_deals SET created_at = '2026-06-01 10:00:00+00'");
        $actor = $this->admin();

        // Won in another year than it was started in.
        self::mockTime('2027-02-01 10:00:00 UTC');
        foreach ([$generated => 'Premium 2026', $typed => 'Sommeraktion'] as $id => $name) {
            $this->em->clear();
            $this->dispatch(new WinDeal($id, Package::Premium, 240000, 'new', $actor));

            self::assertSame(
                ['name' => $name, 'stage_code' => 'won', 'package' => 'premium', 'amount_rappen' => 240000],
                $this->connection->fetchAssociative('SELECT name, stage_code, package, amount_rappen FROM crm_deals WHERE id = ?', [$id]),
            );
        }
    }

    public function test_the_invoice_task_goes_to_an_admin_and_is_due_today(): void
    {
        $sales = AdminUserFactory::createOne();
        $oldest = $this->admin();
        $this->admin();
        $deal = DealFactory::createOne(['owner' => $sales]);

        // 2027 in Zurich, still 2026 in UTC.
        self::mockTime('2026-12-31 23:30:00 UTC');
        $this->dispatch(new WinDeal($deal->id(), Package::Standard, 120000, 'new', $sales->id()));

        self::assertSame(
            [[
                'kind' => 'invoice',
                'title' => 'Rechnung stellen',
                'deal_id' => $deal->id(),
                'company_id' => null,
                'due_on' => '2027-01-01',
                'assignee_id' => $oldest,
                'created_by_id' => null,
                'done_at' => null,
                'is_renewal' => false,
            ]],
            $this->connection->fetchAllAssociative('SELECT kind, title, deal_id, company_id, due_on, assignee_id, created_by_id, done_at, is_renewal FROM crm_tasks'),
        );
    }

    public function test_on_a_deal_without_an_owner_the_invoice_task_is_everybodys(): void
    {
        $actor = $this->admin();
        $deal = DealFactory::createOne(['company' => CompanyFactory::createOne(['owner' => AdminUserFactory::createOne()])]);

        $this->dispatch(new WinDeal($deal->id(), Package::Standard, 120000, 'new', $actor));

        self::assertSame([null], $this->connection->fetchFirstColumn("SELECT assignee_id FROM crm_tasks WHERE kind = 'invoice'"));
    }

    public function test_a_won_deal_that_is_lost_leaves_no_open_invoice_task(): void
    {
        $actor = $this->admin();
        $deal = DealFactory::createOne();
        $this->dispatch(new WinDeal($deal->id(), Package::Premium, 120000, 'new', $actor));

        $this->dispatch(new MoveDealStage($deal->id(), 'lost', 'won', $actor, LostReason::Budget));

        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_tasks WHERE deal_id = ?', $deal->id()));
    }

    public function test_leaving_won_removes_the_open_task_and_winning_again_writes_a_new_one(): void
    {
        $actor = $this->admin();
        $deal = DealFactory::createOne();

        $this->dispatch(new WinDeal($deal->id(), Package::Premium, 120000, 'new', $actor));
        $first = $this->connection->fetchOne('SELECT id FROM crm_tasks WHERE deal_id = ?', [$deal->id()]);
        $this->dispatch(new MoveDealStage($deal->id(), 'offer', 'won', $actor));
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_tasks WHERE deal_id = ?', $deal->id()));

        $this->dispatch(new WinDeal($deal->id(), Package::Premium, 130000, 'offer', $actor));
        $tasks = $this->connection->fetchAllAssociative('SELECT id, kind, done_at FROM crm_tasks WHERE deal_id = ?', [$deal->id()]);
        self::assertCount(1, $tasks);
        self::assertNotSame($first, $tasks[0]['id']);
        self::assertSame(['invoice', null], [$tasks[0]['kind'], $tasks[0]['done_at']]);
    }

    public function test_a_done_task_stays_and_winning_again_writes_none(): void
    {
        $actor = $this->admin();
        $deal = DealFactory::createOne();
        $this->dispatch(new WinDeal($deal->id(), Package::Premium, 120000, 'new', $actor));

        $this->connection->executeStatement('UPDATE crm_tasks SET done_at = CURRENT_TIMESTAMP WHERE deal_id = ?', [$deal->id()]);
        $this->em->clear();
        $this->dispatch(new MoveDealStage($deal->id(), 'offer', 'won', $actor));
        $this->dispatch(new WinDeal($deal->id(), Package::Premium, 140000, 'offer', $actor));

        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_tasks WHERE deal_id = ?', $deal->id()));
        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_tasks WHERE deal_id = ? AND done_at IS NOT NULL', $deal->id()));
        self::assertSame(1, $this->rows("SELECT count(*) FROM crm_deals WHERE id = ? AND stage_code = 'won' AND amount_rappen = 140000", $deal->id()));
    }

    public function test_leaving_won_completes_an_open_renewal_invoice_and_keeps_an_open_downgrade(): void
    {
        $deal = DealFactory::new()->inStage('won')->create();
        TaskFactory::createOne(['deal' => $deal, 'kind' => TaskKind::RenewalInvoice]);
        TaskFactory::createOne(['deal' => $deal, 'kind' => TaskKind::Downgrade]);

        self::mockTime('2027-01-15 10:00:00 UTC');
        $this->dispatch(new MoveDealStage($deal->id(), 'offer', 'won', $this->admin()));

        self::assertSame(
            ['downgrade' => null, 'renewal_invoice' => '2027-01-15 10:00'],
            $this->connection->fetchAllKeyValue("SELECT kind, to_char(done_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') FROM crm_tasks WHERE deal_id = ? ORDER BY kind", [$deal->id()]),
        );
    }

    public function test_a_won_deal_is_left_alone(): void
    {
        $deal = DealFactory::new()->inStage('won')->create(['package' => Package::Standard, 'amountRappen' => 90000]);

        $this->dispatch(new WinDeal($deal->id(), Package::Premium, 240000, 'offer', $this->admin()));

        self::assertSame(
            ['package' => 'standard', 'amount_rappen' => 90000],
            $this->connection->fetchAssociative('SELECT package, amount_rappen FROM crm_deals WHERE id = ?', [$deal->id()]),
        );
        $this->assertNothingElseWritten();
    }

    public function test_another_phase_than_the_expected_one_is_stale(): void
    {
        $deal = DealFactory::new()->inStage('contacted')->create();

        self::assertSame('stage', $this->failure(new WinDeal($deal->id(), Package::Premium, 240000, 'new', $this->admin()), StaleProperty::class)->field);

        $this->assertUnsold($deal->id(), 'contacted');
    }

    public function test_gratis_is_no_sale(): void
    {
        $deal = DealFactory::createOne();

        self::assertSame(Package::Free, $this->failure(new WinDeal($deal->id(), Package::Free, 0, 'new', $this->admin()), PackageNotForSale::class)->package);

        $this->assertUnsold($deal->id(), 'new');
    }

    public function test_an_unknown_deal_is_refused(): void
    {
        $this->failure(new WinDeal(EntityId::generate(), Package::Premium, 240000, 'new', $this->admin()), DealNotFound::class);

        $this->assertNothingElseWritten();
    }

    public function test_the_eintrag_keeps_its_package(): void
    {
        $venue = VenueFactory::new()->withoutLocation(null)->create();
        $deal = DealFactory::createOne(['company' => CompanyFactory::new()->withVenue($venue)->create(), 'venue' => $venue]);

        $this->dispatch(new WinDeal($deal->id(), Package::Premium, 240000, 'new', $this->admin()));

        self::assertSame('free', $this->connection->fetchOne('SELECT package FROM venues WHERE id = ?', [$venue->id()]));
    }

    public function test_the_audit_row_names_package_and_price(): void
    {
        $deal = DealFactory::new()->inStage('offer')->create();

        $this->dispatch(new WinDeal($deal->id(), Package::Premium, 240000, 'offer', $this->admin()));

        self::assertEquals(
            [['command' => WinDeal::class, 'changes' => ['from' => 'offer', 'to' => 'won', 'package' => 'premium', 'amount' => 240000]]],
            $this->auditRows('deal', $deal->id()),
        );
    }

    private function admin(): string
    {
        return AdminUserFactory::createOne(['role' => AdminRole::Admin])->id();
    }

    private function assertUnsold(string $dealId, string $phase): void
    {
        self::assertSame(
            ['stage_code' => $phase, 'package' => null, 'amount_rappen' => null],
            $this->connection->fetchAssociative('SELECT stage_code, package, amount_rappen FROM crm_deals WHERE id = ?', [$dealId]),
        );
        $this->assertNothingElseWritten();
    }

    private function assertNothingElseWritten(): void
    {
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_tasks'));
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_activities'));
    }
}
