<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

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
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * The panel «Aktivierung» on a deal's page with its dialogs «Paket aktivieren» and «Laufzeit ändern» (S39), as a
 * Mitarbeiter. The handlers' rules are in `ActivateDealPackageTest` and `ChangeContractTermTest`.
 */
final class DealActivationTest extends WebTestCase
{
    use AdminSession;
    use ClockSensitiveTrait;
    use Factories;
    use ForgedPosts;

    private const string UNKNOWN = '/admin/crm/deals/019a0000-0000-7000-8000-000000000000';

    public function test_anonymous_is_sent_to_the_login(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->deal();

        foreach (['aktivieren', 'laufzeit'] as $action) {
            $this->client->request('POST', $this->url($deal).'/'.$action, server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

            self::assertResponseRedirects('/admin/login');
        }
        $this->assertNothingHappened($deal, $venue);
    }

    public function test_an_unknown_deal_is_a_404(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->post(self::UNKNOWN.'/aktivieren', 'deal_activate', ['startOn' => '2027-01-01', 'months' => '12', 'expected' => 'free']);
        self::assertResponseStatusCodeSame(404);

        $this->post(self::UNKNOWN.'/laufzeit', 'deal_term', ['startOn' => '2027-01-01', 'endOn' => '2028-01-01']);
        self::assertResponseStatusCodeSame(404);
    }

    public function test_a_waiting_deal_shows_what_it_sold_and_offers_the_activation(): void
    {
        // The first of January on Zurich's calendar.
        self::mockTime('2026-12-31 23:30:00 UTC');
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal] = $this->deal();

        $panel = $this->page($deal)->filter('#aktivierung');

        self::assertSame('Aktivierung', $panel->filter('h2')->first()->text());
        self::assertSame('Gewonnen, noch nicht aktiviert', $panel->filter('.crm-side__name')->text());
        self::assertSame(['Verkauft: Premium', 'Auf dem Eintrag «Schloss Seeblick»: Gratis'], $this->details($panel));
        self::assertStringNotContainsString('Laufzeit ', $panel->filter('.crm-side__list')->text());
        $button = $panel->filter('.card__head button');
        self::assertSame(['Paket aktivieren', 'deal-activate', 'show-modal'], [$button->text(), $button->attr('commandfor'), $button->attr('command')]);
        self::assertSame(['deal-activate'], $this->dialogs($panel));
        self::assertSame([], $this->openDialogs());

        $form = $panel->filter('#deal-activate-form');
        self::assertSame('«Schloss Seeblick» hat heute das Paket Gratis. Mit dem Aktivieren gilt Premium, und die Laufzeit beginnt.', $form->filter('p')->first()->text());
        self::assertSame(
            ['2027-01-01', '12', 'free'],
            [$form->filter('#deal_activate_startOn')->attr('value'), $form->filter('#deal_activate_months')->attr('value'), $form->filter('#deal_activate_expected')->attr('value')],
        );
        self::assertSame('01.01.2028', $form->filter('[data-term-end]')->text());
    }

    public function test_a_granted_package_is_named_as_not_paid(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal, 'venue' => $venue] = $this->deal(current: Package::Premium, granted: true);

        $page = $this->page($deal);

        self::assertSame(['Verkauft: Premium', 'Auf dem Eintrag «Schloss Seeblick»: Premium (nicht bezahlt)'], $this->details($page->filter('#aktivierung')));
        self::assertStringContainsString('hat heute das Paket Premium (nicht bezahlt).', $page->filter('#deal-activate-form p')->first()->text());

        $this->client->submit($page->filter('#deal-activate-form')->form());

        self::assertResponseRedirects($this->url($deal), 303);
        self::assertSame(['package' => 'premium', 'award' => null, 'package_granted' => false], $this->packageOf($venue));
    }

    public function test_activating_gives_the_eintrag_the_package_and_the_deal_its_term_without_a_task(): void
    {
        $this->logInAs(AdminRole::Editor);
        // Somebody a task «Rechnung stellen» would go to.
        AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        ['deal' => $deal, 'venue' => $venue] = $this->deal(award: Award::Empfehlung);

        $this->activate($deal, '2027-01-01', '13');

        self::assertResponseRedirects($this->url($deal), 303);
        self::assertSame(['package' => 'premium', 'award' => 'empfehlung', 'package_granted' => false], $this->packageOf($venue));
        self::assertSame(['2027-01-01', '2028-02-01'], $this->termOf($deal));
        self::assertSame(0, $this->taskCount());
        self::assertSame([1, 1], [$this->auditRows('deal', $deal->id()), $this->auditRows('venue', (string) $venue->number())]);
        self::assertSame([$venue->number()], $this->purger()->venues);
        self::assertSame(1, $this->purger()->listings);

        $crawler = $this->client->followRedirect();

        self::assertSelectorTextContains('.toast', 'Das Paket ist aktiviert. Die Laufzeit steht beim Deal.');
        $panel = $crawler->filter('#aktivierung');
        self::assertSame(['Auf dem Eintrag «Schloss Seeblick»: Premium'], $this->details($panel));
        self::assertStringContainsString('Laufzeit 01.01.2027 bis 01.02.2028', $panel->filter('.crm-side__list')->text());
        self::assertSame('Laufzeit ändern', $panel->filter('.card__head button')->text());
        self::assertSame(['deal-term'], $this->dialogs($panel));
    }

    /**
     * @return iterable<string, array{string, string, string, string}> start, months, the refused field, its message
     */
    public static function refusedActivations(): iterable
    {
        $months = 'Bitte eine ganze Zahl von 1 bis 60 eingeben.';
        $date = 'Bitte ein gültiges Datum eingeben.';
        yield 'no month' => ['2027-03-15', '0', 'months', $months];
        yield 'one month too many' => ['2027-03-15', '61', 'months', $months];
        yield 'months left empty' => ['2027-03-15', '', 'months', $months];
        yield 'half a month' => ['2027-03-15', '1.5', 'months', $months];
        yield 'months in words' => ['2027-03-15', 'zwölf', 'months', $months];
        yield 'no start' => ['', '24', 'startOn', $date];
        yield 'no such day' => ['2027-02-30', '24', 'startOn', $date];
    }

    #[DataProvider('refusedActivations')]
    public function test_a_refused_activation_comes_back_open_with_what_was_typed(string $startOn, string $months, string $field, string $message): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal, 'venue' => $venue] = $this->deal();

        $this->activate($deal, $startOn, $months);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['deal-activate'], $this->openDialogs());
        $form = $this->client->getCrawler()->filter('dialog#deal-activate #deal-activate-form');
        self::assertSame([$startOn, $months], [(string) $form->filter('#deal_activate_startOn')->attr('value'), (string) $form->filter('#deal_activate_months')->attr('value')]);
        self::assertSame([$message], $this->texts($form->filter('.field__error')));
        self::assertSame('true', $form->filter('#deal_activate_'.$field)->attr('aria-invalid'));
        self::assertSame('–', $form->filter('[data-term-end]')->text());
        self::assertSame('free', $form->filter('#deal_activate_expected')->attr('value'));
        $this->assertNothingHappened($deal, $venue);

        // The page that came back works.
        $this->client->submit($form->form(['deal_activate[startOn]' => '2027-03-15', 'deal_activate[months]' => '24']));

        self::assertResponseRedirects($this->url($deal), 303);
        self::assertSame(['2027-03-15', '2029-03-15'], $this->termOf($deal));
    }

    public function test_a_package_changed_meanwhile_is_stale(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal, 'venue' => $venue] = $this->deal();
        $form = $this->page($deal)->filter('#deal-activate-form')->form();
        $this->connection->executeStatement("UPDATE venues SET package = 'standard' WHERE id = ?", [$venue->id()]);

        $this->client->submit($form);

        $this->assertFlash($deal, 'Das Paket dieses Eintrags wurde inzwischen geändert.');
        $this->assertNothingHappened($deal, $venue, 'standard');
    }

    public function test_an_activated_deal_is_not_activated_again(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal, 'venue' => $venue] = $this->deal();
        $form = $this->page($deal)->filter('#deal-activate-form')->form(['deal_activate[startOn]' => '2027-01-01']);
        $this->client->submit($form);
        $this->client->followRedirect();

        $form['deal_activate[startOn]'] = '2027-06-01';
        $this->client->submit($form);

        $this->assertFlash($deal, 'Dieser Deal wartet nicht mehr auf die Aktivierung.');
        self::assertSame(['2027-01-01', '2028-01-01'], $this->termOf($deal));
        self::assertSame([1, 1], [$this->auditRows('deal', $deal->id()), $this->auditRows('venue', (string) $venue->number())]);
    }

    #[TestWith(['gold'])]
    #[TestWith([''])]
    public function test_an_unreadable_expected_package_changes_nothing(string $expected): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal, 'venue' => $venue] = $this->deal();

        $this->post($this->url($deal).'/aktivieren', 'deal_activate', ['_token' => 'csrf-token', 'startOn' => '2027-01-01', 'months' => '12', 'expected' => $expected]);

        $this->assertFlash($deal, 'Das hat nicht geklappt.');
        $this->assertNothingHappened($deal, $venue);
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $server
     */
    #[DataProvider('forgedPosts')]
    public function test_a_forged_post_changes_nothing(array $fields, array $server): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $waiting, 'venue' => $venue] = $this->deal();
        ['deal' => $running] = $this->deal(current: Package::Premium, startOn: '2026-03-01', endOn: '2027-02-28');

        $this->post($this->url($waiting).'/aktivieren', 'deal_activate', $fields + ['startOn' => '2027-01-01', 'months' => '12', 'expected' => 'free'], $server);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['deal-activate'], $this->openDialogs());
        self::assertCount(1, $this->client->getCrawler()->filter('#deal-activate-form .form-error'));
        $this->assertNothingHappened($waiting, $venue);

        $this->post($this->url($running).'/laufzeit', 'deal_term', $fields + ['startOn' => '', 'endOn' => '', 'expectedStartOn' => '2026-03-01', 'expectedEndOn' => '2027-02-28'], $server);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['deal-term'], $this->openDialogs());
        self::assertCount(1, $this->client->getCrawler()->filter('#deal-term-form .form-error'));
        self::assertSame(['2026-03-01', '2027-02-28'], $this->termOf($running));
        self::assertSame(0, $this->auditRows('deal', $running->id()));
    }

    public function test_a_won_deal_that_does_not_wait_shows_its_missing_term(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal] = $this->deal(current: Package::Premium);

        $panel = $this->page($deal)->filter('#aktivierung');

        self::assertCount(0, $panel->filter('.crm-side__name'));
        self::assertSame(['Auf dem Eintrag «Schloss Seeblick»: Premium'], $this->details($panel));
        self::assertStringContainsString('Noch keine Laufzeit', $panel->filter('.crm-side__list')->text());
        $button = $panel->filter('.card__head button');
        self::assertSame(['Laufzeit ändern', 'deal-term', 'show-modal'], [$button->text(), $button->attr('commandfor'), $button->attr('command')]);
        self::assertSame(['deal-term'], $this->dialogs($panel));
        self::assertSame([], $this->openDialogs());
    }

    #[TestWith(['2026-03-01', null, 'Laufzeit ab 01.03.2026'])]
    #[TestWith([null, '2027-02-28', 'Laufzeit bis 28.02.2027'])]
    #[TestWith(['2026-03-01', '2027-02-28', 'Laufzeit 01.03.2026 bis 28.02.2027'])]
    public function test_a_deal_that_is_not_won_shows_only_its_term(?string $startOn, ?string $endOn, string $term): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal] = $this->deal('offer', startOn: $startOn, endOn: $endOn);

        $panel = $this->page($deal)->filter('#aktivierung');

        self::assertSame($term, $panel->filter('.crm-side__list')->text());
        self::assertSame('Laufzeit ändern', $panel->filter('.card__head button')->text());
        self::assertSame(['deal-term'], $this->dialogs($panel));
        self::assertSame(
            [(string) $startOn, (string) $endOn],
            [(string) $panel->filter('#deal_term_startOn')->attr('value'), (string) $panel->filter('#deal_term_endOn')->attr('value')],
        );
    }

    public function test_a_deal_that_is_neither_won_nor_has_a_term_has_no_panel(): void
    {
        $this->logInAs(AdminRole::Editor);

        foreach (['new', 'offer', 'lost'] as $stage) {
            $page = $this->page($this->deal($stage)['deal']);

            self::assertCount(0, $page->filter('#aktivierung, #deal-activate, #deal-term'), $stage);
            self::assertCount(0, $page->filter('[commandfor="deal-activate"], [commandfor="deal-term"]'), $stage);
        }
    }

    public function test_a_corrected_term_is_saved(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal, 'venue' => $venue] = $this->deal(current: Package::Premium, startOn: '2026-03-01', endOn: '2027-02-28');

        $this->changeTerm($deal, '2026-04-01', '2027-03-31');

        $crawler = $this->assertFlash($deal, 'Die Laufzeit ist gespeichert.');
        self::assertStringContainsString('Laufzeit 01.04.2026 bis 31.03.2027', $crawler->filter('#aktivierung .crm-side__list')->text());
        self::assertSame(['2026-04-01', '2027-03-31'], $this->termOf($deal));
        self::assertSame([1, 0], [$this->auditRows('deal', $deal->id()), $this->auditRows('venue', (string) $venue->number())]);
        self::assertSame(0, $this->taskCount());
    }

    public function test_both_dates_can_be_emptied(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal] = $this->deal(current: Package::Premium, startOn: '2026-03-01', endOn: '2027-02-28');

        $this->changeTerm($deal, '', '');

        $crawler = $this->assertFlash($deal, 'Die Laufzeit ist gespeichert.');
        self::assertStringContainsString('Noch keine Laufzeit', $crawler->filter('#aktivierung .crm-side__list')->text());
        self::assertSame([null, null], $this->termOf($deal));
        self::assertSame(1, $this->auditRows('deal', $deal->id()));
    }

    public function test_a_deal_whose_end_is_emptied_waits_again(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal] = $this->deal(startOn: '2026-03-01', endOn: '2027-02-28');

        $this->changeTerm($deal, '2026-03-01', '');

        $crawler = $this->assertFlash($deal, 'Die Laufzeit ist gespeichert.');
        self::assertSame(['2026-03-01', null], $this->termOf($deal));
        self::assertSame(['deal-activate'], $this->dialogs($crawler->filter('#aktivierung')));
    }

    /**
     * On a deal that is not won the page also has the dialog «Gewonnen», which must stay closed.
     */
    #[TestWith(['won'])]
    #[TestWith(['offer'])]
    public function test_an_end_before_the_start_comes_back_open(string $stage): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal] = $this->deal($stage, startOn: '2026-03-01', endOn: '2027-02-28');

        $this->changeTerm($deal, '2027-06-01', '2027-05-31');

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['deal-term'], $this->openDialogs());
        self::assertCount('offer' === $stage ? 1 : 0, $this->client->getCrawler()->filter('dialog#deal-win'));
        $form = $this->client->getCrawler()->filter('dialog#deal-term #deal-term-form');
        self::assertSame(['2027-06-01', '2027-05-31'], [$form->filter('#deal_term_startOn')->attr('value'), $form->filter('#deal_term_endOn')->attr('value')]);
        self::assertSame(['Das Ende liegt vor dem Beginn.'], $this->texts($form->filter('.field__error')));
        self::assertSame('true', $form->filter('#deal_term_endOn')->attr('aria-invalid'));
        self::assertSame(['2026-03-01', '2027-02-28'], $this->termOf($deal));
        self::assertSame(0, $this->auditRows('deal', $deal->id()));
    }

    public function test_a_day_that_does_not_exist_is_refused_in_the_term_too(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal] = $this->deal(current: Package::Premium, startOn: '2026-03-01', endOn: '2027-02-28');

        $this->changeTerm($deal, '2026-03-01', '2027-02-30');

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['deal-term'], $this->openDialogs());
        $form = $this->client->getCrawler()->filter('#deal-term-form');
        self::assertSame('2027-02-30', $form->filter('#deal_term_endOn')->attr('value'));
        self::assertSame(['Bitte ein gültiges Datum eingeben.'], $this->texts($form->filter('.field__error')));
        self::assertSame(['2026-03-01', '2027-02-28'], $this->termOf($deal));
    }

    public function test_a_term_changed_meanwhile_is_stale(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal] = $this->deal(current: Package::Premium, startOn: '2026-03-01', endOn: '2027-02-28');
        $form = $this->page($deal)->filter('#deal-term-form')->form(['deal_term[endOn]' => '2027-03-31']);
        $this->connection->executeStatement("UPDATE crm_deals SET contract_end_on = '2027-12-31' WHERE id = ?", [$deal->id()]);

        $this->client->submit($form);

        $crawler = $this->assertFlash($deal, 'Die Laufzeit wurde inzwischen geändert.');
        self::assertStringContainsString('Laufzeit 01.03.2026 bis 31.12.2027', $crawler->filter('#aktivierung .crm-side__list')->text());
        self::assertSame(['2026-03-01', '2027-12-31'], $this->termOf($deal));
        self::assertSame(0, $this->auditRows('deal', $deal->id()));
    }

    public function test_an_unchanged_term_is_saved_without_an_audit_row(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal] = $this->deal(current: Package::Premium, startOn: '2026-03-01', endOn: '2027-02-28');

        $this->client->submit($this->page($deal)->filter('#deal-term-form')->form());

        $this->assertFlash($deal, 'Die Laufzeit ist gespeichert.');
        self::assertSame(['2026-03-01', '2027-02-28'], $this->termOf($deal));
        self::assertSame(0, $this->auditRows('deal', $deal->id()));
    }

    /**
     * Winning is the sale and writes the invoice task; the Eintrag changes with the activation, which writes no second.
     */
    public function test_winning_leaves_the_eintrag_as_it_is_and_the_activation_adds_no_second_task(): void
    {
        $this->logInAs(AdminRole::Editor);
        AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        ['deal' => $deal, 'venue' => $venue] = $this->deal('offer', current: Package::Standard);

        $this->client->submit($this->page($deal)->filter('#deal-win-form')->form(['deal_win[package]' => 'premium', 'deal_win[amount]' => "2'400"]));

        self::assertResponseRedirects($this->url($deal), 303);
        self::assertSame(['package' => 'standard', 'award' => null, 'package_granted' => false], $this->packageOf($venue));
        self::assertSame([null, null], $this->termOf($deal));
        self::assertSame(0, $this->auditRows('venue', (string) $venue->number()));
        self::assertSame([], $this->purger()->venues);
        self::assertSame(1, $this->taskCount());
        self::assertSame('Gewonnen, noch nicht aktiviert', $this->client->followRedirect()->filter('#aktivierung .crm-side__name')->text());

        $this->activate($deal, '2027-01-01', '12');

        self::assertResponseRedirects($this->url($deal), 303);
        self::assertSame('premium', $this->packageOf($venue)['package']);
        self::assertSame(1, $this->taskCount());
    }

    /**
     * R-127: a term typed before the activation existed stays, also on an Eintrag with another package.
     */
    public function test_an_existing_term_survives_another_inline_edit(): void
    {
        $this->logInAs(AdminRole::Editor);
        ['deal' => $deal] = $this->deal(startOn: '2026-03-01', endOn: '2027-02-28');

        $token = (string) $this->client->request('GET', '/admin')->filter('meta[name="csrf-token"]')->attr('content');
        $this->client->request(
            'PATCH',
            '/admin/api/crm/deals/'.$deal->id(),
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $token],
            content: json_encode(['field' => 'amount', 'value' => "1'250", 'expected' => null], \JSON_THROW_ON_ERROR),
        );

        self::assertResponseIsSuccessful();
        self::assertSame(125000, (int) $this->connection->fetchOne('SELECT amount_rappen FROM crm_deals WHERE id = ?', [$deal->id()]));
        self::assertSame(['2026-03-01', '2027-02-28'], $this->termOf($deal));
        $panel = $this->page($deal)->filter('#aktivierung');
        self::assertStringContainsString('Laufzeit 01.03.2026 bis 28.02.2027', $panel->filter('.crm-side__list')->text());
        self::assertSame(['deal-term'], $this->dialogs($panel));
    }

    /**
     * A Premium deal of a Location whose Eintrag is «Schloss Seeblick».
     *
     * @return array{deal: Deal, venue: Venue}
     */
    private function deal(string $stage = 'won', Package $current = Package::Free, bool $granted = false, ?Award $award = null, ?string $startOn = null, ?string $endOn = null): array
    {
        $venues = VenueFactory::new()->withoutLocation(null);
        $venue = ($granted ? $venues->grantedPackage($current) : $venues->package($current))->award($award)->create(['name' => 'Schloss Seeblick']);

        return [
            'deal' => DealFactory::new()->inStage($stage)->create([
                'company' => CompanyFactory::new()->withVenue($venue)->create(),
                'venue' => $venue,
                'package' => Package::Premium,
                'contractStartOn' => null === $startOn ? null : new \DateTimeImmutable($startOn),
                'contractEndOn' => null === $endOn ? null : new \DateTimeImmutable($endOn),
            ]),
            'venue' => $venue,
        ];
    }

    private function url(Deal $deal): string
    {
        return '/admin/crm/deals/'.$deal->id();
    }

    private function page(Deal $deal): Crawler
    {
        $page = $this->client->request('GET', $this->url($deal));
        self::assertResponseIsSuccessful();

        return $page;
    }

    private function activate(Deal $deal, string $startOn, string $months): void
    {
        $this->client->submit($this->page($deal)->filter('#deal-activate-form')->form(['deal_activate[startOn]' => $startOn, 'deal_activate[months]' => $months]));
    }

    private function changeTerm(Deal $deal, string $startOn, string $endOn): void
    {
        $this->client->submit($this->page($deal)->filter('#deal-term-form')->form(['deal_term[startOn]' => $startOn, 'deal_term[endOn]' => $endOn]));
    }

    /**
     * A POST that no form on the page would send.
     *
     * @param array<string, string> $fields
     * @param array<string, string> $server
     */
    private function post(string $url, string $form, array $fields, array $server = ['HTTP_SEC_FETCH_SITE' => 'same-origin']): void
    {
        $this->client->request('POST', $url, [$form => $fields], server: $server);
    }

    private function assertFlash(Deal $deal, string $message): Crawler
    {
        self::assertResponseRedirects($this->url($deal), 303);
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', $message);

        return $crawler;
    }

    private function assertNothingHappened(Deal $deal, Venue $venue, string $package = 'free'): void
    {
        self::assertSame(['package' => $package, 'award' => null, 'package_granted' => false], $this->packageOf($venue));
        self::assertSame([null, null], $this->termOf($deal));
        self::assertSame([0, 0], [$this->auditRows('deal', $deal->id()), $this->auditRows('venue', (string) $venue->number())]);
        self::assertSame(0, $this->taskCount());
    }

    /**
     * @return list<string>
     */
    private function details(Crawler $panel): array
    {
        return $this->texts($panel->filter('.crm-side__detail'));
    }

    /**
     * @return list<string>
     */
    private function texts(Crawler $nodes): array
    {
        return $nodes->each(static fn (Crawler $node): string => $node->text());
    }

    /**
     * @return list<string>
     */
    private function dialogs(Crawler $panel): array
    {
        return $panel->filter('dialog')->each(static fn (Crawler $dialog): string => (string) $dialog->attr('id'));
    }

    /**
     * @return list<string> the dialogs of the whole page that open by themselves
     */
    private function openDialogs(): array
    {
        return $this->client->getCrawler()->filter('dialog[data-dialog-open]')->each(static fn (Crawler $dialog): string => (string) $dialog->attr('id'));
    }

    /**
     * @return array<string, mixed>
     */
    private function packageOf(Venue $venue): array
    {
        $row = $this->connection->fetchAssociative('SELECT package, award, package_granted FROM venues WHERE id = ?', [$venue->id()]);
        self::assertIsArray($row);

        return $row;
    }

    /**
     * @return list<mixed> the stored start and end
     */
    private function termOf(Deal $deal): array
    {
        $row = $this->connection->fetchNumeric('SELECT contract_start_on, contract_end_on FROM crm_deals WHERE id = ?', [$deal->id()]);
        self::assertIsArray($row);

        return $row;
    }

    private function taskCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT count(*) FROM crm_tasks');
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
