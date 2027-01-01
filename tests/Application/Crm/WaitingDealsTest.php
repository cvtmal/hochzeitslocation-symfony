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
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * The list «Gewonnen, noch nicht aktiviert» (S39), as a Mitarbeiter. Which deals wait is `DealActivationQueryTest`'s,
 * the dialog's fields are `DealActivationTest`'s.
 */
final class WaitingDealsTest extends WebTestCase
{
    use AdminSession;
    use CountsQueries;
    use Factories;

    private const string LIST = '/admin/crm/deals/aktivierung';

    public function test_anonymous_is_sent_to_the_login(): void
    {
        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, self::LIST, server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

            self::assertResponseRedirects('/admin/login');
        }
    }

    public function test_the_rows_have_the_oldest_win_first(): void
    {
        $this->logInAs(AdminRole::Editor);
        $newer = $this->deal('Seeblick Events', wonOn: '2026-12-20', sold: Package::Standard);
        $older = $this->deal('Gutshof AG', wonOn: '2026-11-03', current: Package::Premium, granted: true);
        // R-127: its term was typed before the activation existed.
        $this->deal('Waldhaus GmbH', wonOn: '2026-01-10', endOn: '2027-01-09');

        $page = $this->page();

        self::assertSame('Gewonnen, noch nicht aktiviert 2', $page->filter('h1')->text());
        self::assertSame(
            [
                ['Gutshof AG Hochzeiten 2027', 'Premium', 'Premium (nicht bezahlt)', '03.11.2026'],
                ['Seeblick Events Hochzeiten 2027', 'Standard', 'Gratis', '20.12.2026'],
            ],
            $this->rows($page),
        );
        self::assertSame(['/admin/crm/deals/'.$older->id(), '/admin/crm/deals/'.$newer->id()], $page->filter('#waiting-deals tbody .crm-list__link')->extract(['href']));
        $actions = $page->filter('#waiting-deals tbody a.btn');
        self::assertSame([$this->url($older), $this->url($newer)], $actions->extract(['href']));
        self::assertSame(['Paket aktivieren für Gutshof AG', 'Paket aktivieren für Seeblick Events'], $actions->extract(['aria-label']));
        self::assertCount(0, $page->filter('dialog#deal-activate'));
        self::assertStringNotContainsString('Waldhaus GmbH', $page->filter('main')->text());
    }

    public function test_the_page_shows_no_price(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = $this->deal('Seeblick Events');

        foreach ([self::LIST, $this->url($deal)] as $url) {
            $main = $this->page($url)->filter('main');

            self::assertStringContainsString('Seeblick Events', $main->text());
            self::assertStringNotContainsString('CHF', $main->html());
            self::assertDoesNotMatchRegularExpression("/2(?:'|’|&#039;)?400/u", $main->text());
        }
    }

    public function test_a_picked_deal_opens_its_dialog_which_posts_to_the_list(): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->deal('Gutshof AG', wonOn: '2026-11-03');
        $deal = $this->deal('Seeblick Events', sold: Package::Standard, venue: 'Schloss Seeblick');

        $page = $this->page($this->url($deal));

        self::assertSame(['deal-activate'], $page->filter('dialog[data-dialog-open]')->extract(['id']));
        self::assertCount(1, $page->filter('dialog#deal-activate'));
        $form = $page->filter('dialog#deal-activate #deal-activate-form');
        self::assertSame('«Schloss Seeblick» hat heute das Paket Gratis. Mit dem Aktivieren gilt Standard, und die Laufzeit beginnt.', $form->filter('p')->first()->text());
        self::assertSame(['post', $this->url($deal)], [strtolower((string) $form->attr('method')), $form->attr('action')]);
        self::assertCount(2, $this->rows($page));
    }

    public function test_a_query_that_names_no_waiting_deal_gives_the_list_alone(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = $this->deal('Seeblick Events');
        $active = $this->deal('Waldhaus GmbH', endOn: '2027-01-09');

        foreach (['?deal='.$active->id(), '?deal=019a0000-0000-7000-8000-000000000000', '?deal=x', '?deal=', '?deal[]=x', '?deal[]='.$deal->id()] as $query) {
            $page = $this->page(self::LIST.$query);

            self::assertCount(0, $page->filter('dialog#deal-activate, dialog[data-dialog-open]'), $query);
            self::assertCount(1, $this->rows($page), $query);
        }
    }

    public function test_activating_from_the_list_takes_the_row_away(): void
    {
        $this->logInAs(AdminRole::Editor);
        // Somebody a task «Rechnung stellen» would go to.
        AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $deal = $this->deal('Seeblick Events');
        $other = $this->deal('Gutshof AG');

        $this->activate($deal, '2027-01-01', '13');

        self::assertResponseRedirects(self::LIST, 303);
        self::assertSame(['package' => 'premium', 'package_granted' => false, 'contract_start_on' => '2027-01-01', 'contract_end_on' => '2028-02-01'], $this->stored($deal));
        self::assertSame(['package' => 'free', 'package_granted' => false, 'contract_start_on' => null, 'contract_end_on' => null], $this->stored($other));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM crm_tasks'));

        $page = $this->client->followRedirect();

        self::assertSelectorTextContains('.toast', 'Das Paket ist aktiviert.');
        self::assertSame(['Gutshof AG Hochzeiten 2027'], array_column($this->rows($page), 0));
        self::assertCount(0, $page->filter('dialog#deal-activate'));
    }

    public function test_a_refused_length_comes_back_open_with_what_was_typed(): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->deal('Gutshof AG');
        $deal = $this->deal('Seeblick Events');

        $this->activate($deal, '2027-03-15', '61');

        self::assertResponseStatusCodeSame(422);
        $page = $this->client->getCrawler();
        self::assertSame(['deal-activate'], $page->filter('dialog[data-dialog-open]')->extract(['id']));
        self::assertSame(['2027-03-15', '61'], [$page->filter('#deal_activate_startOn')->attr('value'), $page->filter('#deal_activate_months')->attr('value')]);
        self::assertSame('Bitte eine ganze Zahl von 1 bis 60 eingeben.', $page->filter('#deal-activate-form .field__error')->text());
        self::assertCount(2, $this->rows($page));
        self::assertSame(['package' => 'free', 'package_granted' => false, 'contract_start_on' => null, 'contract_end_on' => null], $this->stored($deal));

        // The page that came back works.
        $this->client->submit($page->filter('#deal-activate-form')->form(['deal_activate[months]' => '60']));

        self::assertResponseRedirects(self::LIST, 303);
        self::assertSame('2032-03-15', $this->stored($deal)['contract_end_on']);
    }

    public function test_a_deal_activated_meanwhile_is_gone(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = $this->deal('Seeblick Events');
        $form = $this->page($this->url($deal))->filter('#deal-activate-form')->form(['deal_activate[startOn]' => '2027-06-01']);
        $this->activate($deal, '2027-01-01', '12');
        $this->client->followRedirect();

        $this->client->submit($form);

        self::assertResponseRedirects(self::LIST, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'Dieser Deal wartet nicht mehr auf die Aktivierung.');
        self::assertSame(['2027-01-01', '2028-01-01'], [$this->stored($deal)['contract_start_on'], $this->stored($deal)['contract_end_on']]);
    }

    public function test_an_empty_list_says_so(): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->deal('Waldhaus GmbH', endOn: '2027-01-09');

        $page = $this->page();

        self::assertSame('Gewonnen, noch nicht aktiviert 0', $page->filter('h1')->text());
        self::assertStringContainsString('Kein gewonnener Deal wartet auf die Aktivierung.', $page->filter('main')->text());
        self::assertCount(0, $page->filter('main .crm-list__link'));
    }

    #[TestWith(['/admin/crm/deals'])]
    #[TestWith(['/admin/crm/deals?ansicht=liste'])]
    public function test_the_deal_pages_link_to_the_list(string $url): void
    {
        $this->logInAs(AdminRole::Editor);

        $link = $this->page($url)->filter('.deal-header__actions a[href="'.self::LIST.'"]');

        self::assertSame(['Noch nicht aktiviert'], $link->extract(['_text']));
    }

    public function test_the_statements_do_not_grow_with_the_rows(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = $this->deal('Seeblick Events');
        // The first request also runs what the later ones keep.
        $this->page();
        $one = [$this->queriesOf(self::LIST), $this->queriesOf($this->url($deal))];

        foreach (['Gutshof AG', 'Waldhaus GmbH', 'Remise AG', 'Villa Sole'] as $company) {
            $this->deal($company);
        }

        self::assertSame($one, [$this->queriesOf(self::LIST), $this->queriesOf($this->url($deal))]);
        self::assertSame($one[0], $one[1], 'The dialog needs no statement of its own.');
        self::assertCount(5, $this->rows($this->client->getCrawler()));
    }

    /**
     * A won deal of CHF 2'400; it waits unless it has an end.
     */
    private function deal(string $company, string $wonOn = '2026-12-01', Package $sold = Package::Premium, Package $current = Package::Free, bool $granted = false, ?string $endOn = null, string $venue = 'Festsaal'): Deal
    {
        $venues = VenueFactory::new()->withoutLocation(null);
        $eintrag = ($granted ? $venues->grantedPackage($current) : $venues->package($current))->create(['name' => $venue]);

        return DealFactory::new()->inStage('won', new \DateTimeImmutable($wonOn.' 12:00:00 UTC'))->create([
            'name' => 'Hochzeiten 2027',
            'company' => CompanyFactory::new()->withVenue($eintrag)->create(['name' => $company]),
            'venue' => $eintrag,
            'package' => $sold,
            'amountRappen' => 240000,
            'contractEndOn' => null === $endOn ? null : new \DateTimeImmutable($endOn),
        ]);
    }

    private function url(Deal $deal): string
    {
        return self::LIST.'?deal='.$deal->id();
    }

    private function page(string $url = self::LIST): Crawler
    {
        $page = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return $page;
    }

    private function activate(Deal $deal, string $startOn, string $months): void
    {
        $this->client->submit($this->page($this->url($deal))->filter('#deal-activate-form')->form(['deal_activate[startOn]' => $startOn, 'deal_activate[months]' => $months]));
    }

    /**
     * @return list<list<string>> each row's cells without the action
     */
    private function rows(Crawler $page): array
    {
        return $page->filter('#waiting-deals tbody tr')->each(
            static fn (Crawler $row): array => \array_slice($row->filter('td')->each(static fn (Crawler $cell): string => $cell->text()), 0, 4),
        );
    }

    /**
     * @return array<string, mixed> the Eintrag's package and the deal's term
     */
    private function stored(Deal $deal): array
    {
        $row = $this->connection->fetchAssociative('SELECT v.package, v.package_granted, d.contract_start_on, d.contract_end_on FROM crm_deals d JOIN venues v ON v.id = d.venue_id WHERE d.id = ?', [$deal->id()]);
        self::assertIsArray($row);

        return $row;
    }
}
