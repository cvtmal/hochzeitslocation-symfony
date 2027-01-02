<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Admin\Entity\AdminUser;
use App\Admin\ValueObject\AdminRole;
use App\Crm\Command\CreateCompany;
use App\Crm\Command\CreateCompanyForVenue;
use App\Crm\Entity\Company;
use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\ContactFactory;
use App\Factory\VenueFactory;
use App\Portal\Event\LocationSubmitted;
use App\Portal\Event\PackageRequested;
use App\Portal\Event\PortalEvents;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * #67 D10: a package request from the price page reaches the CRM through the real listener and bus. It lands on the
 * Location that knows the address, else on a new one from the one Eintrag that answers inquiries under it, else on a
 * new one by hand. A request from the entry flow names its venue and lands on that venue's Location (#104). There it is
 * a `package_request` entry nobody on staff wrote and a task to answer it, due two days on by Zurich's calendar.
 */
final class RecordPackageRequestTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use DispatchesCrmCommands;
    use Factories;
    use RollsBackDatabase;

    public function test_a_known_company_address_puts_the_entry_and_the_task_on_that_company(): void
    {
        $this->admin();
        $company = $this->companyWithEmail('info@seeblick.example.ch');
        CompanyFactory::createOne();
        $requestId = EntityId::generate();

        $this->publishes($this->event($requestId, email: 'Info@Seeblick.Example.ch'));

        self::assertSame(2, $this->rows('SELECT count(*) FROM crm_companies'));
        self::assertSame([$company->id()], $this->connection->fetchFirstColumn('SELECT company_id FROM crm_activity_companies WHERE activity_id = ?', [$requestId]));
        self::assertSame([$company->id()], $this->connection->fetchFirstColumn('SELECT company_id FROM crm_tasks'));
    }

    public function test_a_known_contact_address_finds_its_company(): void
    {
        $this->admin();
        $company = CompanyFactory::createOne();
        ContactFactory::createOne(['company' => $company, 'email' => 'laura@seeblick.example.ch']);

        $this->publishes($this->event(email: 'laura@seeblick.example.ch'));

        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_companies'));
        self::assertSame([$company->id()], $this->connection->fetchFirstColumn('SELECT company_id FROM crm_activity_companies'));
        self::assertSame([$company->id()], $this->connection->fetchFirstColumn('SELECT company_id FROM crm_tasks'));
    }

    public function test_a_venue_inquiry_address_without_a_company_creates_the_company_of_that_venue(): void
    {
        $this->admin();
        $venue = $this->venueWithInquiryEmail('Schloss Seeblick', 'Info@Seeblick.example.ch');
        $requestId = EntityId::generate();

        $this->publishes($this->event($requestId, location: 'Seeblick Events', email: 'info@seeblick.example.ch'));

        $company = $this->connection->fetchAllAssociative('SELECT id, name, origin, venue_id, email FROM crm_companies');
        self::assertCount(1, $company);
        $companyId = $company[0]['id'];
        self::assertIsString($companyId);
        self::assertSame(
            ['id' => $companyId, 'name' => 'Schloss Seeblick', 'origin' => 'venue', 'venue_id' => $venue->id(), 'email' => 'info@seeblick.example.ch'],
            $company[0],
        );
        self::assertSame([$companyId], $this->connection->fetchFirstColumn('SELECT company_id FROM crm_activity_companies WHERE activity_id = ?', [$requestId]));
        self::assertSame([$companyId], $this->connection->fetchFirstColumn('SELECT company_id FROM crm_tasks'));
        self::assertSame([CreateCompanyForVenue::class], $this->connection->fetchFirstColumn('SELECT command FROM admin_audit_log'));
    }

    public function test_an_unknown_address_creates_a_manual_company_named_after_the_location_without_a_venue(): void
    {
        $this->admin();
        // Neither may answer: another address on a Location, and an address two Einträge share.
        $this->companyWithEmail('info@anderswo.example.ch');
        $this->venueWithInquiryEmail('Schloss Seeblick', 'info@seeblick.example.ch');
        $this->venueWithInquiryEmail('Seeblick Scheune', 'info@seeblick.example.ch');
        $requestId = EntityId::generate();

        $this->publishes($this->event($requestId, location: 'Seeblick Events', email: ' Info@Seeblick.example.ch '));

        $companyId = $this->connection->fetchOne('SELECT company_id FROM crm_activity_companies WHERE activity_id = ?', [$requestId]);
        self::assertIsString($companyId);
        self::assertSame(2, $this->rows('SELECT count(*) FROM crm_companies'));
        self::assertSame(
            ['name' => 'Seeblick Events', 'origin' => 'manual', 'venue_id' => null, 'email' => 'info@seeblick.example.ch', 'phone' => '044 123 45 67', 'website' => null, 'owner_id' => null],
            $this->connection->fetchAssociative('SELECT name, origin, venue_id, email, phone, website, owner_id FROM crm_companies WHERE id = ?', [$companyId]),
        );
        self::assertSame([$companyId], $this->connection->fetchFirstColumn('SELECT company_id FROM crm_tasks'));
        self::assertSame([CreateCompany::class], $this->connection->fetchFirstColumn('SELECT command FROM admin_audit_log'));
    }

    public function test_a_request_with_a_venue_goes_to_the_company_of_that_venue_not_to_the_oldest_with_the_address(): void
    {
        $this->admin();
        $oldest = $this->companyWithEmail('info@seeblick.example.ch');
        $this->connection->executeStatement("UPDATE crm_companies SET created_at = '2026-01-01 00:00:00+00' WHERE id = ?", [$oldest->id()]);
        $venue = $this->venueWithInquiryEmail('Seeblick Scheune', 'info@seeblick.example.ch');
        $company = CompanyFactory::new()->withVenue($venue)->create();
        $requestId = EntityId::generate();

        $this->publishes($this->event($requestId, venueId: $venue->id()));

        self::assertSame(2, $this->rows('SELECT count(*) FROM crm_companies'));
        self::assertSame([$company->id()], $this->connection->fetchFirstColumn('SELECT company_id FROM crm_activity_companies WHERE activity_id = ?', [$requestId]));
        self::assertSame([$company->id()], $this->connection->fetchFirstColumn('SELECT company_id FROM crm_tasks'));
        self::assertSame(0, $this->rows('SELECT count(*) FROM admin_audit_log'));
    }

    public function test_a_request_with_an_unlinked_venue_creates_its_company_once(): void
    {
        $this->admin();
        $known = $this->companyWithEmail('info@seeblick.example.ch');
        // It has an Eintrag of its own; one without would get this venue (SelfSignupTest).
        $this->connection->executeStatement('UPDATE crm_companies SET venue_id = ? WHERE id = ?', [VenueFactory::createOne()->id(), $known->id()]);
        $venue = $this->venueWithInquiryEmail('Seeblick Scheune', 'info@seeblick.example.ch');
        $requestId = EntityId::generate();

        $this->publishes($this->event($requestId, venueId: $venue->id()));
        $this->events()->locationSubmitted(new LocationSubmitted($venue->id(), $venue->name(), 'info@seeblick.example.ch', 'Petra', 'Keller', null));

        $created = $this->connection->fetchAllAssociative('SELECT id, name, venue_id FROM crm_companies WHERE id <> ?', [$known->id()]);
        self::assertCount(1, $created);
        $companyId = $created[0]['id'];
        self::assertIsString($companyId);
        self::assertSame(['id' => $companyId, 'name' => 'Seeblick Scheune', 'venue_id' => $venue->id()], $created[0]);
        self::assertSame([$companyId], $this->connection->fetchFirstColumn('SELECT company_id FROM crm_activity_companies WHERE activity_id = ?', [$requestId]));
        self::assertSame([$companyId], $this->connection->fetchFirstColumn('SELECT company_id FROM crm_tasks'));
        // The entry of the request and the one of the submitted location.
        self::assertSame([$companyId, $companyId], $this->connection->fetchFirstColumn('SELECT company_id FROM crm_activity_companies'));
        self::assertSame([CreateCompanyForVenue::class], $this->connection->fetchFirstColumn('SELECT command FROM admin_audit_log'));
    }

    public function test_the_entry_is_a_package_request_nobody_wrote_with_the_package_in_the_title_and_the_message_in_the_body(): void
    {
        self::mockTime('2026-12-12 10:15:00 UTC');
        $this->admin();
        $this->companyWithEmail('info@seeblick.example.ch');
        $requestId = EntityId::generate();

        $this->publishes($this->event($requestId, package: Package::Premium, message: "Wir haben zwei Säle.\nBitte ruft uns an."));

        self::assertSame([[
            'id' => $requestId,
            'type_code' => 'package_request',
            'actor_id' => null,
            'title' => 'Anfrage Premium',
            'body' => "Name: Petra Keller\nLocation: Schloss Seeblick\nE-Mail: info@seeblick.example.ch\nTelefon: 044 123 45 67\n\nNachricht: Wir haben zwei Säle.\nBitte ruft uns an.",
            'payload' => '{}',
            'occurred_at' => '2026-12-12 10:15:00',
        ]], $this->connection->fetchAllAssociative("SELECT id, type_code, actor_id, title, body, payload::text AS payload, to_char(occurred_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS') AS occurred_at FROM crm_activities"));
    }

    public function test_the_entry_leaves_out_a_phone_and_a_message_nobody_gave(): void
    {
        $this->admin();
        $this->companyWithEmail('info@seeblick.example.ch');

        $this->publishes($this->event(package: Package::Standard, phone: null, message: null));

        self::assertSame(
            ['title' => 'Anfrage Standard', 'body' => "Name: Petra Keller\nLocation: Schloss Seeblick\nE-Mail: info@seeblick.example.ch"],
            $this->connection->fetchAssociative('SELECT title, body FROM crm_activities'),
        );
    }

    public function test_the_task_is_open_on_the_company_for_its_owner_and_due_two_days_on(): void
    {
        self::mockTime('2026-12-12 10:15:00 UTC');
        $this->admin();
        $owner = AdminUserFactory::createOne();
        $company = $this->companyWithEmail('info@seeblick.example.ch', $owner);

        $this->publishes($this->event(location: 'Seeblick Events'));

        self::assertSame([[
            'title' => 'Paketanfrage beantworten: Seeblick Events',
            'due_on' => '2026-12-14',
            'done_at' => null,
            'assignee_id' => $owner->id(),
            'created_by_id' => null,
            'company_id' => $company->id(),
            'deal_id' => null,
            'is_renewal' => false,
        ]], $this->connection->fetchAllAssociative('SELECT title, due_on, done_at, assignee_id, created_by_id, company_id, deal_id, is_renewal FROM crm_tasks'));
    }

    public function test_the_due_date_counts_from_the_day_in_zurich(): void
    {
        // 00:30 on the 13th in Zurich.
        self::mockTime('2026-12-12 23:30:00 UTC');
        $this->admin();
        $this->companyWithEmail('info@seeblick.example.ch');

        $this->publishes($this->event());

        self::assertSame('2026-12-15', $this->connection->fetchOne('SELECT due_on FROM crm_tasks'));
    }

    public function test_a_company_without_an_active_owner_passes_the_task_to_the_oldest_active_admin(): void
    {
        $admin = $this->admin();
        $owner = AdminUserFactory::createOne();
        $this->companyWithEmail('info@seeblick.example.ch', $owner);
        $this->connection->executeStatement('UPDATE admin_users SET is_active = false WHERE id = ?', [$owner->id()]);
        $this->em->refresh($owner);

        $this->publishes($this->event());
        // A new company has no owner at all.
        $this->publishes($this->event(email: 'info@anderswo.example.ch'));

        self::assertSame([$admin->id(), $admin->id()], $this->connection->fetchFirstColumn('SELECT assignee_id FROM crm_tasks'));
    }

    public function test_with_nobody_active_the_request_stands_and_leaves_no_entry_without_its_task(): void
    {
        $requestId = EntityId::generate();

        $this->publishes($this->event($requestId, location: 'Seeblick Events'));
        // Whatever the same request flushes later must not bring the entry back.
        $this->em->flush();

        self::assertSame(['Seeblick Events'], $this->connection->fetchFirstColumn('SELECT name FROM crm_companies'));
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_activities'));
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_tasks'));
    }

    public function test_record_package_request_writes_no_audit_row(): void
    {
        $this->admin();
        $this->companyWithEmail('info@seeblick.example.ch');

        $this->publishes($this->event());

        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_activities'));
        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_tasks'));
        self::assertSame(0, $this->rows('SELECT count(*) FROM admin_audit_log'));
    }

    private function publishes(PackageRequested $event): void
    {
        $this->events()->packageRequested($event);
    }

    private function events(): PortalEvents
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return new PortalEvents($dispatcher, new NullLogger());
    }

    private function event(
        ?string $requestId = null,
        string $location = 'Schloss Seeblick',
        string $email = 'info@seeblick.example.ch',
        ?string $phone = '044 123 45 67',
        Package $package = Package::Standard,
        ?string $message = 'Wir haben zwei Säle.',
        ?string $venueId = null,
    ): PackageRequested {
        return new PackageRequested($requestId ?? EntityId::generate(), 'Petra Keller', $location, $email, $phone, $package, $message, $venueId);
    }

    /**
     * The end of `TaskAssignee`'s chain: without an active admin no task can be written.
     */
    private function admin(): AdminUser
    {
        return AdminUserFactory::createOne(['role' => AdminRole::Admin]);
    }

    private function companyWithEmail(string $email, ?AdminUser $owner = null): Company
    {
        return CompanyFactory::new()
            ->afterInstantiate(static fn (Company $company) => $company->changeEmail($email))
            ->create(['owner' => $owner]);
    }

    private function venueWithInquiryEmail(string $name, string $email): Venue
    {
        return VenueFactory::new()
            ->withoutLocation(null)
            ->afterInstantiate(static fn (Venue $venue) => $venue->changeContact(null, $email, null, null))
            ->create(['name' => $name]);
    }
}
