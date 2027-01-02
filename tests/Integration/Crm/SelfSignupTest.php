<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Admin\Entity\AdminUser;
use App\Admin\ValueObject\AdminRole;
use App\Crm\Entity\Company;
use App\Crm\Entity\DealStage;
use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\ContactFactory;
use App\Factory\DealFactory;
use App\Factory\VenueFactory;
use App\Portal\Event\LocationAccepted;
use App\Portal\Event\LocationSubmitted;
use App\Portal\Event\PackageRequested;
use App\Portal\Event\PackageWithdrawn;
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
 * #131: what a venue chooses, orders and gets accepted in the portal, through the real listeners and bus. One deal
 * without «Zuständig», won on «Annehmen», and one invoice as a draft.
 */
final class SelfSignupTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use DispatchesCrmCommands;
    use Factories;
    use RollsBackDatabase;

    private const string EMAIL = 'petra@seeblick.example.ch';

    public function test_chosen_twice_and_ordered_is_one_deal_with_the_last_price_and_no_task(): void
    {
        $first = $this->admin();
        $second = AdminUserFactory::createOne(['role' => AdminRole::Editor]);
        $venue = $this->venue();

        $this->choose($venue, Package::Standard, 12500);
        $this->choose($venue, Package::Premium, 32500);
        $this->choose($venue, Package::Premium, 32500);
        self::assertSame(0, $this->rows('SELECT count(*) FROM admin_notifications'));
        $this->order($venue, Package::Premium, 32500);

        $deals = $this->deals();
        self::assertCount(1, $deals);
        self::assertSame(
            ['venue_id' => $venue->id(), 'stage_code' => DealStage::NEW, 'package' => 'premium', 'amount_rappen' => 32500, 'owner_id' => null, 'started_by_id' => null],
            array_diff_key($deals[0], ['id' => 1, 'name' => 1]),
        );
        self::assertStringStartsWith('Premium ', (string) $deals[0]['name']);
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_tasks'));
        self::assertSame(
            ['Standard gewählt', 'Premium gewählt', 'Premium bestellt'],
            $this->connection->fetchFirstColumn("SELECT title FROM crm_activities WHERE type_code = 'package_request' ORDER BY created_at, id"),
        );
        self::assertSame(3, $this->rows('SELECT count(*) FROM crm_activity_deals'));
        $notified = $this->connection->fetchFirstColumn('SELECT user_id FROM admin_notifications');
        self::assertEqualsCanonicalizing([$first->id(), $second->id()], $notified);
    }

    public function test_a_prospect_typed_in_by_hand_gets_the_eintrag_and_a_second_venue_its_own_location(): void
    {
        $this->admin();
        $prospect = CompanyFactory::createOne();
        ContactFactory::createOne(['company' => $prospect, 'email' => self::EMAIL]);
        $venue = $this->venue();
        $other = $this->venue();

        $this->choose($venue, Package::Standard, 12500);
        $this->choose($other, Package::Standard, 12500);

        self::assertSame($prospect->id(), $this->connection->fetchOne('SELECT id FROM crm_companies WHERE venue_id = ?', [$venue->id()]));
        self::assertSame(2, $this->rows('SELECT count(*) FROM crm_companies'));
        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_deals WHERE venue_id = ?', $other->id()));
    }

    public function test_an_open_deal_of_sales_takes_the_order_and_keeps_its_owner(): void
    {
        $owner = $this->admin();
        $venue = $this->venue();
        $deal = DealFactory::new()->inStage(DealStage::CONTACTED)->create([
            'company' => $this->companyOf($venue), 'venue' => $venue, 'owner' => $owner, 'package' => null, 'amountRappen' => null,
        ]);

        $this->order($venue, Package::Standard, 12500);

        $deals = $this->deals();
        self::assertCount(1, $deals);
        self::assertSame([$deal->id(), DealStage::CONTACTED, 'standard', 12500, $owner->id()], [$deals[0]['id'], $deals[0]['stage_code'], $deals[0]['package'], $deals[0]['amount_rappen'], $deals[0]['owner_id']]);
    }

    public function test_back_to_gratis_leaves_an_entry_on_the_deal(): void
    {
        $this->admin();
        $venue = $this->venue();
        $this->choose($venue, Package::Standard, 12500);

        $this->events()->packageWithdrawn(new PackageWithdrawn($venue->id()));

        self::assertSame(DealStage::NEW, $this->deals()[0]['stage_code']);
        self::assertSame(1, $this->rows("SELECT count(*) FROM crm_activity_deals ad JOIN crm_activities a ON a.id = ad.activity_id WHERE a.title = 'Bezahltes Paket doch nicht gewählt'"));
    }

    public function test_accepting_wins_the_deal_and_drafts_one_invoice_at_the_founding_price(): void
    {
        self::mockTime('2027-07-05 09:00:00 Europe/Zurich');
        $this->admin();
        AdminUserFactory::createOne(['role' => AdminRole::Editor]);
        $venue = $this->venue();
        $this->order($venue, Package::Premium, 32500);

        $this->accept($venue, Package::Premium, 32500);
        $this->accept($venue, Package::Premium, 32500);

        $deals = $this->deals();
        self::assertCount(1, $deals);
        self::assertSame(DealStage::WON, $deals[0]['stage_code']);
        self::assertSame(
            [['title' => 'Rechnung stellen', 'assignee_id' => null]],
            $this->connection->fetchAllAssociative('SELECT title, assignee_id FROM crm_tasks'),
        );
        $invoices = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT i.deal_id, i.state, i.customer_name, i.customer_street, i.customer_postcode, i.customer_city,
                   i.issued_on, i.due_on, l.text, l.unit_price_rappen, i.reference
            FROM billing_invoices i JOIN billing_invoice_lines l ON l.invoice_id = i.id
            SQL);
        self::assertSame([[
            'deal_id' => $deals[0]['id'], 'state' => 'draft', 'customer_name' => 'Seeblick AG', 'customer_street' => 'Seestrasse 1',
            'customer_postcode' => '8001', 'customer_city' => 'Zürich', 'issued_on' => '2027-07-05', 'due_on' => '2027-08-04',
            'text' => 'Paket Premium, erstes Jahr, Gründungsangebot −50 % (regulär CHF 650)', 'unit_price_rappen' => 32500, 'reference' => null,
        ]], $invoices);
        self::assertSame(2, $this->rows("SELECT count(*) FROM admin_notifications WHERE text LIKE 'Rechnungsentwurf für %'"));
    }

    public function test_the_regular_price_is_drafted_with_the_line_of_the_form(): void
    {
        $this->admin();
        $venue = $this->venue();

        // No order reached the CRM before: the accept makes the deal itself.
        $this->accept($venue, Package::Premium, 65000);

        self::assertSame(
            [['text' => 'Paket Premium', 'unit_price_rappen' => 65000]],
            $this->connection->fetchAllAssociative('SELECT text, unit_price_rappen FROM billing_invoice_lines'),
        );
        self::assertSame(DealStage::WON, $this->deals()[0]['stage_code']);
    }

    public function test_without_a_full_address_the_deal_is_won_and_its_task_stays_without_a_draft(): void
    {
        $this->admin();
        $venue = $this->venue(null);

        $this->accept($venue, Package::Standard, 25000);

        self::assertSame(DealStage::WON, $this->deals()[0]['stage_code']);
        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_tasks WHERE done_at IS NULL'));
        self::assertSame(0, $this->rows('SELECT count(*) FROM billing_invoices'));
    }

    public function test_a_deal_won_by_hand_stays_as_it_is(): void
    {
        $this->admin();
        $venue = $this->venue();
        DealFactory::new()->inStage(DealStage::WON)->create([
            'company' => $this->companyOf($venue), 'venue' => $venue, 'package' => Package::Premium, 'amountRappen' => 50000,
        ]);

        $this->order($venue, Package::Premium, 32500);
        $this->accept($venue, Package::Premium, 32500);

        $deals = $this->deals();
        self::assertCount(1, $deals);
        self::assertSame(50000, $deals[0]['amount_rappen']);
        self::assertSame(0, $this->rows('SELECT count(*) FROM billing_invoices'));
        self::assertSame(1, $this->rows("SELECT count(*) FROM crm_activities WHERE title = 'Premium bestellt'"));
    }

    public function test_an_upgrade_beside_a_won_deal_is_a_task_to_answer(): void
    {
        $this->admin();
        $venue = $this->venue();
        DealFactory::new()->inStage(DealStage::WON)->create([
            'company' => $this->companyOf($venue), 'venue' => $venue, 'package' => Package::Standard, 'amountRappen' => 25000,
        ]);

        $this->choose($venue, Package::Premium, 65000);

        self::assertCount(1, $this->deals());
        self::assertSame(1, $this->rows("SELECT count(*) FROM crm_tasks WHERE title LIKE 'Paketanfrage beantworten%'"));
    }

    public function test_an_order_after_a_lost_deal_is_a_new_deal(): void
    {
        $this->admin();
        $venue = $this->venue();
        DealFactory::new()->inStage('lost')->create(['company' => $this->companyOf($venue), 'venue' => $venue]);

        $this->order($venue, Package::Standard, 12500);

        self::assertCount(2, $this->deals());
    }

    public function test_gratis_changes_nothing_in_the_sales(): void
    {
        $this->admin();
        $venue = $this->venue();

        $this->events()->locationSubmitted(new LocationSubmitted($venue->id(), $venue->name(), self::EMAIL, 'Petra', 'Keller', null));
        $this->events()->locationAccepted(new LocationAccepted($venue->id(), self::EMAIL, null, null));

        self::assertSame([], $this->deals());
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_tasks'));
        self::assertSame(0, $this->rows('SELECT count(*) FROM admin_notifications'));
    }

    private function choose(Venue $venue, Package $package, int $rappen): void
    {
        $this->events()->packageRequested(new PackageRequested(EntityId::generate(), 'Petra Keller', $venue->name(), self::EMAIL, null, $package, null, $venue->id(), $rappen));
    }

    private function order(Venue $venue, Package $package, int $rappen): void
    {
        $this->events()->locationSubmitted(new LocationSubmitted($venue->id(), $venue->name(), self::EMAIL, 'Petra', 'Keller', null, $package, $rappen));
    }

    private function accept(Venue $venue, Package $package, int $rappen): void
    {
        $this->events()->locationAccepted(new LocationAccepted($venue->id(), self::EMAIL, $package, $rappen));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function deals(): array
    {
        return $this->connection->fetchAllAssociative('SELECT id, name, venue_id, stage_code, package, amount_rappen, owner_id, started_by_id FROM crm_deals ORDER BY created_at, id');
    }

    private function events(): PortalEvents
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return new PortalEvents($dispatcher, new NullLogger());
    }

    private function admin(): AdminUser
    {
        return AdminUserFactory::createOne(['role' => AdminRole::Admin]);
    }

    private function companyOf(Venue $venue): Company
    {
        return CompanyFactory::new()->afterInstantiate(static fn (Company $company) => $company->assignVenue($venue))->create();
    }

    private function venue(?string $billingAddress = 'Seestrasse 1, 8001 Zürich'): Venue
    {
        return VenueFactory::new()
            ->withoutLocation(null)
            ->afterInstantiate(static fn (Venue $venue) => $venue->changeBilling('Seeblick AG', $billingAddress))
            ->create();
    }
}
