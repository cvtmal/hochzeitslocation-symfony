<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

use App\Admin\ValueObject\AdminRole;
use App\Crm\Command\MoveDealStage;
use App\Crm\Command\WinDeal;
use App\Crm\Entity\Contact;
use App\Crm\Entity\Deal;
use App\Crm\ValueObject\LostReason;
use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\ContactFactory;
use App\Factory\DealFactory;
use App\Factory\TaskFactory;
use App\Factory\VenueFactory;
use App\Tests\Support\Admin\AdminSession;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * A deal's record page (D27, N3, N8): its fields, cards, forms and the delete.
 */
final class DealRecordTest extends WebTestCase
{
    use AdminSession;
    use ClockSensitiveTrait;
    use CountsQueries;
    use Factories;

    public function test_anonymous_is_sent_to_the_login(): void
    {
        $this->client->request('GET', $this->url(DealFactory::createOne()));

        self::assertResponseRedirects('/admin/login');
    }

    public function test_an_unknown_deal_is_a_404(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->client->request('GET', '/admin/crm/deals/019a0000-0000-7000-8000-000000000000');

        self::assertResponseStatusCodeSame(404);
    }

    public function test_the_page_shows_the_deal_with_its_company_venue_and_contacts(): void
    {
        ['user' => $owner] = $this->logInAs(AdminRole::Editor);
        $venue = VenueFactory::new()->withoutLocation(null)->package(Package::Standard)->award(Award::Empfehlung)->create(['name' => 'Schloss Seeblick']);
        $company = CompanyFactory::new()->withVenue($venue)->create(['name' => 'Seeblick Events']);
        ContactFactory::new()->afterInstantiate(static function (Contact $contact): void {
            $contact->changePhone('079 555 12 12');
            $contact->changePosition('Inhaberin');
        })->create(['firstName' => 'Laura', 'lastName' => 'Meier', 'email' => 'laura@seeblick.example', 'company' => $company]);
        ContactFactory::createOne(['firstName' => 'Marc', 'lastName' => 'Widmer', 'email' => null, 'company' => $company]);
        ContactFactory::createOne(['firstName' => 'Pia', 'lastName' => 'Anderswo']);
        $deal = DealFactory::new()->inStage('offer')->create([
            'name' => 'Premium 2027',
            'company' => $company,
            'venue' => $venue,
            'package' => Package::Premium,
            'amountRappen' => 125050,
            'contractEndOn' => new \DateTimeImmutable('2027-12-31'),
            'owner' => $owner,
        ]);

        $crawler = $this->client->request('GET', $this->url($deal));

        self::assertResponseIsSuccessful();
        self::assertSame('Premium 2027', $crawler->filter('h1')->text());
        self::assertSame('Angebot gesendet', $crawler->filter('.crm-record__identity .pill')->text());
        self::assertSame('/admin/crm/locations/'.$company->id(), $crawler->filter('.crm-record__identity a')->attr('href'));
        self::assertSame('Seeblick Events', $crawler->filter('section[aria-labelledby="deal-company-title"] a')->text());
        // The Location's contacts, read-only (#55): what one has is a link to write or to call, and no button.
        self::assertSame(['Laura Meier', 'Marc Widmer'], $crawler->filter('#kontakte .crm-side__name')->each(static fn (Crawler $name): string => $name->text()));
        self::assertSame(
            [['laura@seeblick.example', 'mailto:laura@seeblick.example'], ['079 555 12 12', 'tel:0795551212']],
            $crawler->filter('#kontakte a')->each(static fn (Crawler $link): array => [$link->text(), $link->attr('href')]),
        );
        self::assertSame(['Inhaberin'], $crawler->filter('#kontakte span.crm-side__detail')->each(static fn (Crawler $position): string => $position->text()));
        self::assertCount(0, $crawler->filter('#kontakte button, #kontakte form'));
        self::assertSame('Schloss Seeblick', $crawler->filter('#location .crm-side__link')->text());
        self::assertSame('/admin/locations/'.$venue->number(), $crawler->filter('#location .crm-side__link')->attr('href'));
        // The Eintrag's package and award (#65), not the package the deal sells.
        self::assertSame(['Standard', 'Experten-Tipp'], $crawler->filter('#location .crm-side__detail .pill')->each(static fn (Crawler $pill): string => $pill->text()));
        self::assertSame('deal', $this->timelineProps($crawler)['kind']);
        self::assertSame('/admin/api/crm/deals/'.$deal->id().'/timeline', $this->timelineProps($crawler)['urls']['timeline'] ?? null);
        self::assertNull($this->timelineProps($crawler)['email']);
        self::assertSame(
            ['types' => ['call', 'meeting', 'email_logged'], 'title' => 'Bei Seeblick Events nachfassen'],
            $this->timelineProps($crawler)['nextStep'] ?? null,
        );
    }

    public function test_the_fields_hold_the_stored_value_and_edit_an_amount_as_francs(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::createOne([
            'amountRappen' => 125050,
            'package' => Package::Premium,
            'contractStartOn' => new \DateTimeImmutable('2027-01-01'),
            'expectedCloseOn' => new \DateTimeImmutable('2026-12-24'),
        ]);

        $crawler = $this->client->request('GET', $this->url($deal));

        $fields = array_column($this->propertyProps($crawler)['fields'], null, 'name');
        self::assertSame(['name', 'amount', 'package', 'venue', 'expected_close', 'owner'], array_keys($fields));
        self::assertSame(['amount', '125050', "CHF 1'250.50", "1'250.50"], [$fields['amount']['type'], $fields['amount']['value'], $fields['amount']['display'], $fields['amount']['draft']]);
        self::assertSame(['date', '2026-12-24', '24.12.2026'], [$fields['expected_close']['type'], $fields['expected_close']['value'], $fields['expected_close']['display']]);
        self::assertSame(['select', 'premium', 'Premium'], [$fields['package']['type'], $fields['package']['value'], $fields['package']['display']]);
        self::assertNull($fields['venue']['value']);
        self::assertSame("CHF 1'250.50", $crawler->filter('.record-properties .property__value')->eq(1)->text());
    }

    public function test_the_page_says_when_and_by_whom_the_deal_was_started(): void
    {
        $this->logInAs(AdminRole::Editor);
        $known = DealFactory::createOne([
            'startedBy' => AdminUserFactory::createOne(['displayName' => 'Nora Frei']),
            'owner' => AdminUserFactory::createOne(['displayName' => 'Beat Huber']),
        ]);
        $unknown = DealFactory::createOne(['owner' => AdminUserFactory::createOne()]);
        // Already the second of January in Zurich.
        $this->connection()->executeStatement("UPDATE crm_deals SET created_at = '2027-01-01 23:30:00+00'");

        foreach (['Gestartet am 02.01.2027 von Nora Frei' => $known, 'Gestartet am 02.01.2027' => $unknown] as $line => $deal) {
            $lines = $this->client->request('GET', $this->url($deal))->filter('p.muted')->each(static fn (Crawler $text): string => $text->text());

            self::assertSame([$line], array_values(array_filter($lines, static fn (string $text): bool => str_starts_with($text, 'Gestartet'))));
        }
    }

    #[TestWith([AdminRole::Admin])]
    #[TestWith([AdminRole::Editor])]
    public function test_a_deal_with_package_and_price_open_shows_neither(AdminRole $role): void
    {
        $this->logInAs($role);
        $deal = DealFactory::createOne(['name' => 'Deal 2027']);
        ContactFactory::createOne(['company' => $deal->company(), 'email' => 'laura@seeblick.example']);

        $crawler = $this->client->request('GET', $this->url($deal));

        self::assertResponseIsSuccessful();
        self::assertSame('Deal 2027', $crawler->filter('h1')->text());
        $fields = array_column($this->propertyProps($crawler)['fields'], null, 'name');
        self::assertSame([null, null], [$fields['package']['value'], $fields['amount']['value']]);
        self::assertSame('Für ein Angebot fehlt noch: Paket, Wert.', $crawler->filter('#angebot .crm-side__empty')->text());
        self::assertSame('', (string) $crawler->filter('#deal_win_amount')->attr('value'));
        self::assertStringNotContainsString('CHF 0', $crawler->filter('body')->text());
    }

    public function test_the_venue_select_keeps_a_venue_the_company_lost(): void
    {
        $this->logInAs(AdminRole::Editor);
        $linked = VenueFactory::new()->withoutLocation(null)->create(['name' => 'Alpenhof']);
        $gone = VenueFactory::new()->withoutLocation(null)->create(['name' => 'Altes Haus']);
        $company = CompanyFactory::new()->withVenue($linked)->create();
        $deal = DealFactory::createOne(['company' => $company, 'venue' => $gone]);

        $crawler = $this->client->request('GET', $this->url($deal));

        $fields = array_column($this->propertyProps($crawler)['fields'], null, 'name');
        self::assertSame(['Alpenhof', 'Altes Haus'], array_column($fields['venue']['options'], 'label'));
    }

    public function test_a_deal_without_venue_and_contacts_says_so(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->request('GET', $this->url(DealFactory::createOne()));

        self::assertSame('Dieser Deal hat noch keinen Eintrag.', $crawler->filter('#location .crm-side__empty')->text());
        self::assertSame('Bei dieser Location ist noch kein Kontakt erfasst.', $crawler->filter('#kontakte .crm-side__empty')->text());
        self::assertCount(0, $crawler->filter('#kontakte .btn'));
    }

    #[TestWith([AdminRole::Admin])]
    #[TestWith([AdminRole::Editor])]
    public function test_staff_delete_the_deal(AdminRole $role): void
    {
        $this->logInAs($role);
        $deal = DealFactory::createOne(['name' => 'Premium 2027']);
        $id = $deal->id();
        TaskFactory::createOne(['deal' => $deal]);

        $crawler = $this->client->request('GET', $this->url($deal));
        $this->client->submit($crawler->filter('dialog#deal-delete form[action$="/loeschen"]')->form());

        self::assertResponseRedirects('/admin/crm/deals', 303);
        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT count(*) FROM crm_deals WHERE id = ?', [$id]));
        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT count(*) FROM crm_tasks WHERE deal_id = ?', [$id]));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'Deal «Premium 2027» gelöscht.');
    }

    public function test_a_delete_without_its_token_deletes_nothing(): void
    {
        $this->logInAs(AdminRole::Admin);
        $deal = DealFactory::createOne();
        $id = $deal->id();

        $this->client->request('POST', $this->url($deal).'/loeschen');

        self::assertResponseRedirects('/admin/crm/deals/'.$id, 303);
        self::assertSame(1, (int) $this->connection()->fetchOne('SELECT count(*) FROM crm_deals WHERE id = ?', [$id]));
    }

    public function test_the_stage_form_moves_the_deal(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::createOne();

        $this->clickPhase($deal, 'offer');

        self::assertResponseRedirects('/admin/crm/deals/'.$deal->id(), 303);
        self::assertSame('offer', $this->connection()->fetchOne('SELECT stage_code FROM crm_deals WHERE id = ?', [$deal->id()]));
        self::assertSame(1, $this->auditRows(MoveDealStage::class));
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'Phase gespeichert.');
        self::assertSame('Angebot gesendet', $crawler->filter('.crm-record__identity .pill')->text());
        self::assertStringStartsWith('Andrea Keller hat den Deal «'.$deal->name().'» auf «Angebot gesendet» gesetzt · ', $crawler->filter('.timeline-item--system')->text());
    }

    public function test_every_open_phase_is_one_click_on_the_deal_page(): void
    {
        $this->logInAs(AdminRole::Editor);
        $open = $this->connection()->fetchFirstColumn('SELECT code FROM crm_deal_stages WHERE NOT is_won AND NOT is_lost ORDER BY position');
        $deal = DealFactory::new()->inStage($open[0])->create();

        $crawler = $this->client->request('GET', $this->url($deal));
        self::assertSame($open, $crawler->filter('.deal-phases__steps button')->each(static fn (Crawler $step): ?string => $step->attr('value')));

        foreach ([...\array_slice($open, 1), $open[0]] as $code) {
            $this->clickPhase($deal, $code);
            self::assertSame($code, $this->stageOf($deal));
        }
        self::assertSame(\count($open), $this->auditRows(MoveDealStage::class));
    }

    public function test_the_bar_marks_the_present_phase(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->request('GET', $this->url(DealFactory::new()->inStage('offer')->create()));

        self::assertSame(['offer'], $crawler->filter('[aria-current="step"]')->each(static fn (Crawler $step): ?string => $step->attr('value')));
        self::assertCount(0, $crawler->filter('.deal-phases select, #deal_stage_stage'));
        self::assertStringNotContainsString('Verlustgrund', $crawler->filter('body')->text());
        self::assertNotNull($crawler->filter('#deal_stage_lostReason')->attr('required'));
        self::assertCount(0, $crawler->filter('#deal_stage_lostReason option[selected]:not([value=""])'));
    }

    public function test_gewonnen_asks_for_package_and_price_and_writes_the_invoice_task(): void
    {
        self::mockTime('2026-12-01 09:30:00 UTC');
        $this->logInAs(AdminRole::Editor);
        $admin = AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $venue = VenueFactory::new()->withoutLocation(null)->package(Package::Free)->create();
        $deal = DealFactory::new()->inStage('offer')->create(['company' => CompanyFactory::new()->withVenue($venue)->create(), 'owner' => $admin, 'venue' => $venue, 'package' => Package::Standard, 'amountRappen' => 90000]);

        $crawler = $this->client->request('GET', $this->url($deal));

        $button = $crawler->filter('.deal-phases__close button')->first();
        self::assertSame(['Gewonnen', 'button', 'deal-win'], [$button->text(), $button->attr('type'), $button->attr('commandfor')]);
        self::assertCount(0, $crawler->filter('button[value="won"]'));
        self::assertCount(1, $crawler->filter('dialog#deal-win:not([data-dialog-open])'));
        self::assertSame(['package', 'amount'], [$crawler->filter('#deal_win_package')->attr('data-crm-follow'), $crawler->filter('#deal_win_amount')->attr('data-crm-follow')], 'The fields follow an inline edit.');
        self::assertSame(['standard', '900'], [$crawler->filter('#deal_win_package option[selected]')->attr('value'), $crawler->filter('#deal_win_amount')->attr('value')]);

        $this->submitWin($crawler, 'premium', "2'400");

        self::assertResponseRedirects($this->url($deal), 303);
        self::assertSame(
            ['stage_code' => 'won', 'package' => 'premium', 'amount_rappen' => 240000],
            $this->connection()->fetchAssociative('SELECT stage_code, package, amount_rappen FROM crm_deals WHERE id = ?', [$deal->id()]),
        );
        self::assertSame(
            [['kind' => 'invoice', 'due_on' => '2026-12-01', 'assignee_id' => $admin->id(), 'done_at' => null]],
            $this->connection()->fetchAllAssociative('SELECT kind, due_on, assignee_id, done_at FROM crm_tasks WHERE deal_id = ?', [$deal->id()]),
        );
        self::assertSame('free', $this->connection()->fetchOne('SELECT package FROM venues WHERE id = ?', [$venue->id()]));
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'Phase gespeichert.');
        self::assertCount(0, $crawler->filter('dialog#deal-win'));
    }

    public function test_a_win_without_package_and_price_comes_back_open(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::createOne();

        $this->submitWin($this->client->request('GET', $this->url($deal)), '', '');

        self::assertResponseStatusCodeSame(422);
        $dialog = $this->client->getCrawler()->filter('dialog#deal-win[data-dialog-open]');
        self::assertCount(1, $dialog);
        self::assertCount(2, $dialog->filter('.field__error'));
        self::assertSame(['true', 'true'], [$dialog->filter('#deal_win_package')->attr('aria-invalid'), $dialog->filter('#deal_win_amount')->attr('aria-invalid')]);
        self::assertSame('new', $this->stageOf($deal));
        self::assertSame(0, $this->taskCount());
    }

    public function test_a_win_from_an_outdated_page_is_refused(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::createOne();
        $crawler = $this->client->request('GET', $this->url($deal));
        $this->clickPhase($deal, 'offer');
        $this->client->followRedirect();

        $this->submitWin($crawler, 'premium', '2400');

        self::assertResponseRedirects($this->url($deal), 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'Dieser Deal wurde inzwischen verschoben.');
        self::assertSame('offer', $this->stageOf($deal));
        self::assertSame(0, $this->taskCount());
    }

    public function test_winning_a_won_deal_again_does_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::createOne();
        $crawler = $this->client->request('GET', $this->url($deal));
        $this->connection()->executeStatement("UPDATE crm_deals SET stage_code = 'won', closed_at = CURRENT_TIMESTAMP WHERE id = ?", [$deal->id()]);

        $this->submitWin($crawler, 'premium', '2400');

        self::assertResponseRedirects($this->url($deal), 303);
        self::assertSame(0, $this->auditRows(WinDeal::class));
        self::assertSame(0, $this->taskCount());
    }

    public function test_a_mitarbeiter_sees_the_deals_price_and_no_sum(): void
    {
        $this->logInAs(AdminRole::Editor);
        $company = CompanyFactory::createOne();
        $deal = DealFactory::createOne(['company' => $company, 'amountRappen' => 120000]);
        DealFactory::createOne(['company' => $company, 'amountRappen' => 230000]);

        $crawler = $this->client->request('GET', $this->url($deal));

        self::assertSame("1'200", $crawler->filter('dialog#deal-win #deal_win_amount')->attr('value'));
        self::assertDoesNotMatchRegularExpression("/3(?:'|’|&#039;|\\\\u0027)?500/u", (string) $this->client->getResponse()->getContent());
    }

    #[TestWith(['won', 'Gewonnen am 01.10.2026', 'Verloren'])]
    #[TestWith(['lost', 'Verloren am 01.10.2026', 'Gewonnen'])]
    public function test_a_closed_deal_says_so_and_a_step_reopens_it(string $code, string $sentence, string $other): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::new()->inStage($code, new \DateTimeImmutable('2026-10-01 12:00:00'), 'lost' === $code ? LostReason::Competitor : null)->create();

        $crawler = $this->client->request('GET', $this->url($deal));

        self::assertSame($sentence, $crawler->filter('.deal-phases__state')->text());
        self::assertCount(0, $crawler->filter('[aria-current="step"]'));
        self::assertSame([$other], $crawler->filter('.deal-phases__close button')->each(static fn (Crawler $button): string => $button->text()));
        self::assertCount('won' === $code ? 1 : 0, $crawler->filter('dialog#deal-lost'));
        if ('lost' === $code) {
            self::assertStringNotContainsString('Mitbewerber', $crawler->filter('main')->text());
        }

        $this->clickPhase($deal, 'contacted');

        self::assertSame(
            ['stage_code' => 'contacted', 'closed_at' => null, 'lost_reason' => null],
            $this->connection()->fetchAssociative('SELECT stage_code, closed_at, lost_reason FROM crm_deals WHERE id = ?', [$deal->id()]),
        );
    }

    public function test_lost_needs_a_reason(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::createOne();

        $this->lose($deal);

        self::assertResponseRedirects('/admin/crm/deals/'.$deal->id(), 303);
        self::assertSame('new', $this->connection()->fetchOne('SELECT stage_code FROM crm_deals WHERE id = ?', [$deal->id()]));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'Für «Verloren» bitte einen Grund wählen.');
    }

    public function test_lost_with_a_reason_moves_the_deal(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::createOne();

        $this->lose($deal, 'competitor');

        self::assertSame(['stage_code' => 'lost', 'lost_reason' => 'competitor'], $this->connection()->fetchAssociative('SELECT stage_code, lost_reason FROM crm_deals WHERE id = ?', [$deal->id()]));
    }

    public function test_a_stale_form_is_a_flash(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::createOne();

        $crawler = $this->client->request('GET', $this->url($deal));
        $form = $crawler->filter('.deal-phases button[value="offer"]')->form();
        $this->connection()->executeStatement("UPDATE crm_deals SET stage_code = 'contacted' WHERE id = ?", [$deal->id()]);
        $this->client->submit($form);

        self::assertResponseRedirects('/admin/crm/deals/'.$deal->id(), 303);
        self::assertSame('contacted', $this->connection()->fetchOne('SELECT stage_code FROM crm_deals WHERE id = ?', [$deal->id()]));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'Dieser Deal wurde inzwischen verschoben.');
    }

    public function test_the_same_stage_sends_no_command(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::createOne();

        $this->clickPhase($deal, 'new');

        self::assertSame(0, $this->auditRows(MoveDealStage::class));
    }

    public function test_a_form_from_before_the_deal_was_lost_leaves_the_reason_alone(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::createOne();

        $crawler = $this->client->request('GET', $this->url($deal));
        $form = $crawler->filter('form#deal-lost-form')->form(['deal_stage[lostReason]' => 'competitor']);
        $this->connection()->executeStatement("UPDATE crm_deals SET stage_code = 'lost', lost_reason = 'budget' WHERE id = ?", [$deal->id()]);
        $this->client->submit($form);

        self::assertSame('budget', $this->connection()->fetchOne('SELECT lost_reason FROM crm_deals WHERE id = ?', [$deal->id()]));
        self::assertSame(0, $this->auditRows(MoveDealStage::class));
    }

    public function test_a_stage_the_rows_do_not_have_moves_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::createOne();

        $crawler = $this->client->request('GET', $this->url($deal));
        $form = $crawler->filter('.deal-phases__steps button')->first()->form();
        $form->disableValidation()->setValues(['deal_stage[stage]' => 'archived']);
        $this->client->submit($form);

        self::assertResponseRedirects('/admin/crm/deals/'.$deal->id(), 303);
        self::assertSame(0, $this->auditRows(MoveDealStage::class));
    }

    public function test_the_page_stays_within_its_statements(): void
    {
        ['user' => $owner] = $this->logInAs(AdminRole::Admin);
        $venue = VenueFactory::new()->withoutLocation(null)->create();
        $company = CompanyFactory::new()->withVenue($venue)->create();
        ContactFactory::createMany(3, ['company' => $company]);
        $deal = DealFactory::createOne(['company' => $company, 'venue' => $venue, 'owner' => $owner]);
        TaskFactory::createOne(['deal' => $deal]);

        // The deal with its company, venue and contacts, the owners with the sidebar's badge, the stages, the timeline's
        // activities, the Aufgaben card, the activation panel, the access-request badge, the invoices panel (admins only), the
        // offer panel's two (#119); with the user's refresh 11 in production, past N14's ceiling of 9 on purpose.
        self::assertSame(10, $this->queriesOf($this->url($deal)));
    }

    private function url(Deal $deal): string
    {
        return '/admin/crm/deals/'.$deal->id();
    }

    private function clickPhase(Deal $deal, string $code): void
    {
        $crawler = $this->client->request('GET', $this->url($deal));
        $this->client->submit($crawler->filter('.deal-phases button[value="'.$code.'"]')->form());
    }

    private function submitWin(Crawler $page, string $package, string $amount): void
    {
        $this->client->submit($page->filter('form#deal-win-form')->form(['deal_win[package]' => $package, 'deal_win[amount]' => $amount]));
    }

    private function taskCount(): int
    {
        return (int) $this->connection()->fetchOne('SELECT count(*) FROM crm_tasks');
    }

    private function lose(Deal $deal, string $reason = ''): void
    {
        $crawler = $this->client->request('GET', $this->url($deal));
        $this->client->submit($crawler->filter('form#deal-lost-form')->form(['deal_stage[lostReason]' => $reason]));
    }

    private function stageOf(Deal $deal): string
    {
        return (string) $this->connection()->fetchOne('SELECT stage_code FROM crm_deals WHERE id = ?', [$deal->id()]);
    }

    private function auditRows(string $command): int
    {
        return (int) $this->connection()->fetchOne('SELECT count(*) FROM admin_audit_log WHERE command = ?', [$command]);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    /**
     * @return array<string, mixed>
     */
    private function timelineProps(Crawler $crawler): array
    {
        return $this->islandProps($crawler, 'timeline');
    }

    /**
     * @return array{fields: list<array<string, mixed>>}
     */
    private function propertyProps(Crawler $crawler): array
    {
        /** @var array{fields: list<array<string, mixed>>} $props */
        $props = $this->islandProps($crawler, 'record-properties');

        return $props;
    }

    /**
     * @return array<string, mixed>
     */
    private function islandProps(Crawler $crawler, string $name): array
    {
        /** @var array<string, mixed> $props */
        $props = json_decode((string) $crawler->filter('[data-island="'.$name.'"]')->attr('data-props'), true, flags: \JSON_THROW_ON_ERROR);

        return $props;
    }
}
