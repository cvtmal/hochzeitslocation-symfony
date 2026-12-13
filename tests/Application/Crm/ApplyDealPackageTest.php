<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

use App\Admin\Entity\AdminUser;
use App\Admin\ValueObject\AdminRole;
use App\Crm\Entity\Deal;
use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\VenueFactory;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

/**
 * "Paket anwenden" through HTTP (CRM-8, D20, #65 D6): the record's action and form, the form the board's prompt posts,
 * its tokens, and what a stale or spent offer says. A won deal gives its venue the package it sold; a paid package
 * that changes writes the CRM's "Rechnung stellen" (G15).
 */
final class ApplyDealPackageTest extends WebTestCase
{
    use AdminSession;
    use ClockSensitiveTrait;
    use Factories;
    use ForgedPosts;

    public function test_anonymous_is_sent_to_the_login(): void
    {
        ['deal' => $deal] = $this->won();

        $this->post($deal);

        self::assertResponseRedirects('/admin/login');
    }

    public function test_the_record_offers_the_package_in_its_menu_and_applying_it_ends_the_offer(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal, 'venue' => $venue] = $this->won();

        $crawler = $this->client->request('GET', '/admin/crm/deals/'.$deal->id());

        self::assertResponseIsSuccessful();
        self::assertSame('Paket anwenden', $crawler->filter('[commandfor="deal-package"]')->text());
        self::assertSame('«Schloss Seeblick» hat heute das Paket Gratis. Der Deal verkauft Premium.', $crawler->filter('#deal-package p')->text());
        self::assertSame('free', $crawler->filter('#deal-package-form input[name="expected"]')->attr('value'));

        $this->client->submit($crawler->filter('#deal-package-form')->form(), [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        self::assertResponseRedirects('/admin/crm/deals/'.$deal->id(), 303);
        self::assertSame(['package' => 'premium', 'award' => null], $this->packageOf($venue));
        self::assertSame(1, $this->auditRows('venue', (string) $venue->number()));
        self::assertSame(1, $this->auditRows('deal', $deal->id()));
        self::assertSame([$venue->number()], $this->purger()->venues);
        self::assertSame(1, $this->purger()->listings);

        $crawler = $this->client->followRedirect();

        self::assertSelectorTextContains('.toast', 'Das Paket gilt jetzt auf dem Eintrag.');
        self::assertCount(0, $crawler->filter('[commandfor="deal-package"]'));
        self::assertCount(0, $crawler->filter('#deal-package'));
    }

    public function test_applying_keeps_the_award_and_writes_one_invoice_task_due_today(): void
    {
        self::mockTime('2026-11-30 23:30:00 UTC');
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal, 'venue' => $venue, 'admin' => $admin] = $this->won(package: Package::Standard, award: Award::Empfehlung);

        $this->post($deal, ['expected' => 'standard']);

        self::assertResponseRedirects('/admin/crm/deals/'.$deal->id(), 303);
        self::assertSame(['package' => 'premium', 'award' => 'empfehlung'], $this->packageOf($venue));
        // Due the same day by Zurich's calendar.
        self::assertSame([['title' => 'Rechnung stellen', 'due_on' => '2026-12-01', 'assignee_id' => $admin->id()]], $this->invoiceTasks($venue));

        // The offer is spent: a second click changes nothing and writes no second task.
        $this->client->followRedirect();
        $this->post($deal, ['expected' => 'premium']);

        self::assertCount(1, $this->invoiceTasks($venue));
    }

    public function test_a_standard_deal_makes_a_gratis_venue_standard_with_one_invoice_task(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal, 'venue' => $venue, 'admin' => $admin] = $this->won(dealPackage: Package::Standard);

        $this->post($deal);

        self::assertResponseRedirects('/admin/crm/deals/'.$deal->id(), 303);
        self::assertSame(['package' => 'standard', 'award' => null], $this->packageOf($venue));
        self::assertCount(1, $this->invoiceTasks($venue));
        self::assertSame($admin->id(), $this->invoiceTasks($venue)[0]['assignee_id']);
    }

    public function test_a_refused_apply_writes_no_invoice_task(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal, 'venue' => $venue] = $this->won();

        $this->post($deal, ['expected' => 'standard']);

        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
        self::assertSame([], $this->invoiceTasks($venue));
    }

    public function test_a_deal_without_a_package_has_no_action_and_applies_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal, 'venue' => $venue] = $this->won(dealPackage: null);

        $crawler = $this->client->request('GET', '/admin/crm/deals/'.$deal->id());

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[commandfor="deal-package"]'));
        self::assertCount(0, $crawler->filter('#deal-package'));

        $this->post($deal);

        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
        self::assertSame(0, $this->auditRows('venue', (string) $venue->number()));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'kein Paket mehr');
    }

    public function test_a_venue_with_the_deals_package_has_no_action(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal] = $this->won(package: Package::Premium);

        $crawler = $this->client->request('GET', '/admin/crm/deals/'.$deal->id());

        self::assertCount(0, $crawler->filter('[commandfor="deal-package"]'));
    }

    public function test_a_deal_that_is_not_won_has_no_action(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal] = $this->won('offer');

        $crawler = $this->client->request('GET', '/admin/crm/deals/'.$deal->id());

        self::assertCount(0, $crawler->filter('[commandfor="deal-package"]'));
    }

    public function test_the_board_prompt_comes_back_to_the_board(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal, 'venue' => $venue] = $this->won();

        $this->post($deal, ['return_to' => '/admin/crm/deals?owner=keller']);

        self::assertResponseRedirects('/admin/crm/deals?owner=keller', 303);
        self::assertSame(['package' => 'premium', 'award' => null], $this->packageOf($venue));
    }

    public function test_a_foreign_return_address_goes_to_the_record(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal] = $this->won();

        $this->post($deal, ['return_to' => 'https://example.invalid/admin/']);

        self::assertResponseRedirects('/admin/crm/deals/'.$deal->id(), 303);
    }

    public function test_a_stale_prompt_changes_nothing_and_says_so(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal, 'venue' => $venue] = $this->won();

        $this->post($deal, ['expected' => 'standard']);

        self::assertResponseRedirects('/admin/crm/deals/'.$deal->id(), 303);
        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
        self::assertSame(0, $this->auditRows('deal', $deal->id()));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'wurde inzwischen geändert');
    }

    public function test_a_second_click_says_the_offer_is_gone_without_a_row(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal, 'venue' => $venue] = $this->won();

        $this->post($deal);
        $this->client->followRedirect();
        $this->post($deal);

        self::assertSame(1, $this->auditRows('deal', $deal->id()));
        self::assertSame(1, $this->auditRows('venue', (string) $venue->number()));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'kein Paket mehr');
    }

    public function test_an_unknown_deal_is_a_404(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->client->request('POST', '/admin/crm/deals/019a0000-0000-7000-8000-000000000000/paket', ['_token' => 'csrf-token', 'expected' => 'free'], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        self::assertResponseStatusCodeSame(404);
    }

    public function test_an_expected_package_that_does_not_exist_changes_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal, 'venue' => $venue] = $this->won();

        $this->post($deal, ['expected' => 'gold']);

        self::assertResponseRedirects('/admin/crm/deals/'.$deal->id(), 303);
        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $server
     */
    #[DataProvider('forgedPosts')]
    public function test_a_forged_post_changes_nothing(array $fields, array $server): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal, 'venue' => $venue] = $this->won();

        $this->client->request('POST', '/admin/crm/deals/'.$deal->id().'/paket', $fields + ['expected' => 'free'], server: $server);

        self::assertResponseRedirects('/admin/crm/deals/'.$deal->id(), 303);
        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
    }

    /**
     * An Admin is there to take the invoice task (the session's Editor cannot).
     *
     * @return array{deal: Deal, venue: Venue, admin: AdminUser}
     */
    private function won(string $stage = 'won', ?Package $dealPackage = Package::Premium, Package $package = Package::Free, ?Award $award = null): array
    {
        $venue = VenueFactory::new()->withoutLocation(null)->package($package)->award($award)->create(['name' => 'Schloss Seeblick']);
        $company = CompanyFactory::new()->withVenue($venue)->create();

        return [
            'admin' => AdminUserFactory::createOne(['role' => AdminRole::Admin]),
            'deal' => DealFactory::new()->inStage($stage)->create(['company' => $company, 'venue' => $venue, 'package' => $dealPackage]),
            'venue' => $venue,
        ];
    }

    /**
     * @param array<string, string> $fields
     */
    private function post(Deal $deal, array $fields = []): void
    {
        $this->client->request('POST', '/admin/crm/deals/'.$deal->id().'/paket', $fields + ['_token' => 'csrf-token', 'expected' => 'free'], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
    }

    /**
     * @return array<string, mixed>
     */
    private function packageOf(Venue $venue): array
    {
        $row = $this->connection->fetchAssociative('SELECT package, award FROM venues WHERE number = ?', [$venue->number()]);
        self::assertIsArray($row);

        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function invoiceTasks(Venue $venue): array
    {
        return $this->connection->fetchAllAssociative('SELECT t.title, t.due_on, t.assignee_id FROM crm_tasks t JOIN crm_companies c ON c.id = t.company_id WHERE c.venue_id = ?', [$venue->id()]);
    }

    private function auditRows(string $type, string $id): int
    {
        return (int) $this->connection->fetchOne('SELECT count(*) FROM admin_audit_log WHERE subject_type = ? AND subject_id = ?', [$type, $id]);
    }

    private function purger(): RecordingHttpCachePurger
    {
        $purger = self::getContainer()->get(RecordingHttpCachePurger::class);
        self::assertInstanceOf(RecordingHttpCachePurger::class, $purger);

        return $purger;
    }
}
