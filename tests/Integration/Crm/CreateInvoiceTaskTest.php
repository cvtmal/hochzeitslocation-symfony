<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Admin\ValueObject\AdminRole;
use App\Crm\Command\CreateInvoiceTask;
use App\Crm\Exception\NoTaskAssignee;
use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\VenueFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Event\PaidPackageSet;
use App\Venues\ValueObject\Package;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * G15 (#65): the owner's reminder on the location's company, due the same day by Zurich's calendar, assigned as a
 * renewal task is, and written when a venue's package changes to a paid one (`PaidPackageSet`).
 */
final class CreateInvoiceTaskTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use DispatchesCrmCommands;
    use Factories;
    use RollsBackDatabase;

    public function test_it_writes_the_task_on_the_company_for_its_owner(): void
    {
        self::mockTime('2026-11-02 10:00:00 UTC');
        $owner = AdminUserFactory::createOne();
        $company = CompanyFactory::createOne(['owner' => $owner]);
        $id = EntityId::generate();

        $this->dispatch(new CreateInvoiceTask($id, $company->id()));

        self::assertSame(
            ['title' => 'Rechnung stellen', 'due_on' => '2026-11-02', 'assignee_id' => $owner->id(), 'created_by_id' => null, 'company_id' => $company->id(), 'deal_id' => null, 'is_renewal' => false],
            $this->connection->fetchAssociative('SELECT title, due_on, assignee_id, created_by_id, company_id, deal_id, is_renewal FROM crm_tasks WHERE id = ?', [$id]),
        );
        self::assertSame([['command' => CreateInvoiceTask::class, 'changes' => ['on' => 'company', 'invoice' => true]]], $this->auditRows('task', $id));
    }

    public function test_the_due_date_is_the_day_in_zurich(): void
    {
        self::mockTime('2026-11-30 23:30:00 UTC');
        $company = CompanyFactory::createOne(['owner' => AdminUserFactory::createOne()]);
        $id = EntityId::generate();

        $this->dispatch(new CreateInvoiceTask($id, $company->id()));

        self::assertSame('2026-12-01', $this->connection->fetchOne('SELECT due_on FROM crm_tasks WHERE id = ?', [$id]));
    }

    /**
     * The listener on the app's own dispatcher, as a caller of `VenueEvents::paidPackageSet()` reaches it.
     */
    public function test_the_event_writes_one_task_due_today_on_the_company_of_the_venue(): void
    {
        self::mockTime('2026-11-02 10:00:00 UTC');
        $owner = AdminUserFactory::createOne();
        $venue = VenueFactory::createOne();
        $company = CompanyFactory::new()->withVenue($venue)->create(['owner' => $owner]);

        $this->events()->dispatch(new PaidPackageSet($venue->id(), Package::Standard));

        self::assertSame(
            [['title' => 'Rechnung stellen', 'due_on' => '2026-11-02', 'assignee_id' => $owner->id(), 'company_id' => $company->id()]],
            $this->connection->fetchAllAssociative('SELECT title, due_on, assignee_id, company_id FROM crm_tasks'),
        );
        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_companies'));
    }

    /**
     * A venue made in the CMS has no company: the reminder creates one and hangs the task on it.
     */
    public function test_the_event_creates_the_company_of_a_venue_that_has_none(): void
    {
        $admin = AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $venue = VenueFactory::createOne(['name' => 'Seehaus']);

        $this->events()->dispatch(new PaidPackageSet($venue->id(), Package::Premium));

        self::assertSame(
            [['title' => 'Rechnung stellen', 'assignee_id' => $admin->id(), 'name' => 'Seehaus']],
            $this->connection->fetchAllAssociative('SELECT t.title, t.assignee_id, c.name FROM crm_tasks t JOIN crm_companies c ON c.id = t.company_id WHERE c.venue_id = ?', [$venue->id()]),
        );
    }

    public function test_a_deactivated_owner_passes_it_to_the_oldest_active_admin(): void
    {
        $owner = AdminUserFactory::createOne();
        $company = CompanyFactory::createOne(['owner' => $owner]);
        $this->connection->executeStatement('UPDATE admin_users SET is_active = false');
        $this->em->refresh($owner);
        $admin = AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $id = EntityId::generate();

        $this->dispatch(new CreateInvoiceTask($id, $company->id()));

        self::assertSame($admin->id(), $this->connection->fetchOne('SELECT assignee_id FROM crm_tasks WHERE id = ?', [$id]));
    }

    public function test_with_nobody_active_it_fails_and_writes_nothing(): void
    {
        $this->connection->executeStatement('UPDATE admin_users SET is_active = false');
        $company = CompanyFactory::createOne();

        $this->failure(new CreateInvoiceTask(EntityId::generate(), $company->id()), NoTaskAssignee::class);

        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_tasks'));
    }

    private function events(): EventDispatcherInterface
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }
}
