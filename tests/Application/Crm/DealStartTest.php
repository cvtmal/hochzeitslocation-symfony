<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

use App\Admin\ValueObject\AdminRole;
use App\Crm\Entity\Company;
use App\Factory\CompanyFactory;
use App\Factory\VenueFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\AdminSession;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * The dialog "Deal starten" (S36, S37) on a Location's pages and on «Deals»: one POST starts a deal, which needs only
 * the Location; a refusal is a 422 with the dialog open.
 */
final class DealStartTest extends WebTestCase
{
    use AdminSession;
    use Factories;
    use FailsCommands;

    private const string DEALS = '/admin/crm/deals';
    private const string NEEDS_VENUE = 'Ein Deal braucht einen Eintrag. Diese Location hat noch keinen.';

    public function test_a_deal_starts_from_a_location(): void
    {
        ['user' => $owner] = $this->logInAs(AdminRole::Editor, 'Mia Mitarbeiter');
        $company = self::companyWithVenue('Seeblick Events');

        $crawler = $this->client->request('GET', '/admin/crm/locations/'.$company->id());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#deals button[commandfor="deal-start"][command="show-modal"]');
        self::assertSelectorNotExists('#deal-start[data-dialog-open]');
        self::assertSelectorNotExists('[name="deal_start[company]"]');
        self::assertSame(['', 'standard', 'premium'], $crawler->filter('#deal-start select option')->each(static fn (Crawler $option): string => (string) $option->attr('value')));
        self::assertSame('Noch offen', $crawler->filter('#deal-start select option')->first()->text());
        self::assertSelectorNotExists('#deal-start [required]');

        $this->client->submitForm('Deal starten', ['deal_start[package]' => 'premium', 'deal_start[amount]' => "1'250.50"]);

        $id = $this->assertStarted($company, $owner->id(), 'premium', 125050);
        self::assertSame(1, (int) $this->connection->fetchOne("SELECT count(*) FROM admin_audit_log WHERE subject_type = 'deal' AND subject_id = ?", [$id]));

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', self::expectedName('Premium'));
        self::assertSelectorNotExists('[data-deal-open]');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function views(): iterable
    {
        yield 'board' => [self::DEALS];
        yield 'list' => [self::DEALS.'?ansicht=liste'];
    }

    #[DataProvider('views')]
    public function test_a_deal_starts_from_the_deals_page(string $url): void
    {
        ['user' => $owner] = $this->logInAs(AdminRole::Editor, 'Mia Mitarbeiter');
        $company = self::companyWithVenue('Seeblick Events');

        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.deal-header button[commandfor="deal-start"][command="show-modal"]');
        self::assertSame('/admin/api/crm/companies?eintrag=1', self::comboboxProps($crawler)['url']);

        $this->client->submitForm('Deal starten', [
            'deal_start[company]' => $company->id(),
            'deal_start[package]' => 'standard',
            'deal_start[amount]' => '900',
        ]);

        $this->assertStarted($company, $owner->id(), 'standard', 90000);
    }

    public function test_a_location_page_starts_a_deal_with_package_and_price_open(): void
    {
        ['user' => $starter] = $this->logInAs(AdminRole::Editor);
        $company = self::companyWithVenue();

        $this->client->request('GET', '/admin/crm/locations/'.$company->id().'/deals');
        $this->client->submitForm('Deal starten');

        $this->assertStarted($company, $starter->id(), null, null);
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', self::expectedName('Deal'));
    }

    public function test_the_deals_page_starts_a_deal_from_the_location_alone(): void
    {
        ['user' => $starter] = $this->logInAs(AdminRole::Editor);
        $company = self::companyWithVenue();

        $this->client->request('GET', self::DEALS);
        $this->client->submitForm('Deal starten', ['deal_start[company]' => $company->id()]);

        $this->assertStarted($company, $starter->id(), null, null);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function refusedInput(): iterable
    {
        yield 'Gratis' => ['package', 'free', 'Bitte ein Paket wählen.'];
        yield 'three decimals' => ['amount', '12.345', 'Bitte einen Betrag in Franken'];
    }

    #[DataProvider('refusedInput')]
    public function test_a_refused_start_reopens_the_dialog_with_its_input(string $field, string $value, string $message): void
    {
        $this->logInAs(AdminRole::Editor);
        $url = '/admin/crm/locations/'.self::companyWithVenue()->id().'/deals';

        $values = $this->client->request('GET', $url)->selectButton('Deal starten')->form()->getPhpValues();
        \assert(\is_array($values['deal_start']));
        $values['deal_start'] = [...$values['deal_start'], 'package' => 'premium', 'amount' => '900', $field => $value];
        $crawler = $this->client->request('POST', $url, $values);

        self::assertResponseStatusCodeSame(422);
        $dialog = $crawler->filter('#deal-start[data-dialog-open]');
        self::assertCount(1, $dialog);
        self::assertStringContainsString($message, $dialog->text());
        if ('package' === $field) {
            self::assertSame('900', $dialog->filter('[name="deal_start[amount]"]')->attr('value'));
        } else {
            self::assertSame('premium', $dialog->filter('option[selected]')->attr('value'));
        }
        $this->assertNoDeal();
    }

    public function test_a_refused_start_on_the_deals_page_keeps_the_view_and_the_location(): void
    {
        $this->logInAs(AdminRole::Editor);
        $company = self::companyWithVenue('Seeblick Events');

        $this->client->request('GET', self::DEALS.'?ansicht=liste');
        $crawler = $this->client->submitForm('Deal starten', ['deal_start[company]' => $company->id(), 'deal_start[amount]' => '12.345']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('#deal-start[data-dialog-open]');
        self::assertSelectorExists('#deal-filter-q');
        $props = self::comboboxProps($crawler);
        self::assertSame([$company->id(), 'Seeblick Events'], [$props['value'], $props['display']]);
        $this->assertNoDeal();
    }

    public function test_a_location_must_be_chosen_from_the_list(): void
    {
        $this->logInAs(AdminRole::Editor);

        foreach (['', 'Seeblick', EntityId::generate()] as $company) {
            $this->client->request('GET', self::DEALS);
            $crawler = $this->client->submitForm('Deal starten', [
                'deal_start[company]' => $company,
                'deal_start[package]' => 'premium',
                'deal_start[amount]' => '900',
            ]);

            self::assertResponseStatusCodeSame(422);
            self::assertStringContainsString('Bitte eine Location aus der Liste wählen.', $crawler->filter('#deal-start[data-dialog-open]')->text());
        }
        $this->assertNoDeal();
    }

    public function test_a_location_without_an_eintrag_starts_no_deal(): void
    {
        $this->logInAs(AdminRole::Editor);
        $company = CompanyFactory::createOne();

        foreach (['' => '#deals', '/deals' => '.deal-tab__head'] as $tab => $place) {
            $crawler = $this->client->request('GET', '/admin/crm/locations/'.$company->id().$tab);
            self::assertResponseIsSuccessful();
            self::assertSelectorNotExists('[commandfor="deal-start"]');
            self::assertSelectorNotExists('#deal-start');
            self::assertStringContainsString(self::NEEDS_VENUE, $crawler->filter($place)->text());
        }

        $this->client->request('GET', self::DEALS);
        $crawler = $this->client->submitForm('Deal starten', [
            'deal_start[company]' => $company->id(),
            'deal_start[package]' => 'premium',
            'deal_start[amount]' => '900',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString(self::NEEDS_VENUE, $crawler->filter('#deal-start[data-dialog-open]')->text());
        $this->assertNoDeal();
    }

    public function test_an_eintrag_released_while_the_dialog_was_open_is_refused(): void
    {
        $this->logInAs(AdminRole::Editor);
        $company = self::companyWithVenue();

        $this->client->request('GET', '/admin/crm/locations/'.$company->id().'/deals');
        $this->connection->executeStatement('UPDATE crm_companies SET venue_id = NULL WHERE id = ?', [$company->id()]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $em->clear();
        $crawler = $this->client->submitForm('Deal starten', ['deal_start[package]' => 'premium', 'deal_start[amount]' => '900']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString(self::NEEDS_VENUE, $crawler->filter('.deal-tab__head')->text());
        $this->assertNoDeal();
    }

    public function test_a_posted_location_cannot_replace_the_fixed_one(): void
    {
        $this->logInAs(AdminRole::Editor);
        $url = '/admin/crm/locations/'.self::companyWithVenue()->id().'/deals';

        $values = $this->client->request('GET', $url)->selectButton('Deal starten')->form()->getPhpValues();
        \assert(\is_array($values['deal_start']));
        $values['deal_start'] = [...$values['deal_start'], 'package' => 'premium', 'amount' => '900', 'company' => self::companyWithVenue()->id()];
        $this->client->request('POST', $url, $values);

        self::assertResponseStatusCodeSame(422);
        $this->assertNoDeal();
    }

    public function test_a_missing_token_is_refused(): void
    {
        $this->logInAs(AdminRole::Editor);
        $company = self::companyWithVenue();

        $this->client->request('POST', '/admin/crm/locations/'.$company->id().'/deals', ['deal_start' => ['package' => 'premium', 'amount' => '900']]);

        self::assertResponseStatusCodeSame(422);
        $this->assertNoDeal();
    }

    public function test_an_unknown_failure_is_not_swallowed(): void
    {
        $this->logInAs(AdminRole::Editor);
        $company = self::companyWithVenue();

        $this->commandsFailWith(new \RuntimeException('Database gone.'));
        $this->client->request('GET', '/admin/crm/locations/'.$company->id().'/deals');
        $this->client->submitForm('Deal starten', ['deal_start[package]' => 'premium', 'deal_start[amount]' => '900']);

        self::assertResponseStatusCodeSame(500);
    }

    public function test_the_old_form_address_leads_to_the_board(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->client->request('GET', '/admin/crm/deals/neu?company='.EntityId::generate());

        self::assertResponseRedirects(self::DEALS, 301);
    }

    private static function companyWithVenue(string $name = 'Alpenhof'): Company
    {
        return CompanyFactory::new()->withVenue(VenueFactory::new()->withoutLocation(null)->create())->create(['name' => $name]);
    }

    private static function expectedName(string $package): string
    {
        return $package.' '.(new \DateTimeImmutable('now', new \DateTimeZone('Europe/Zurich')))->format('Y');
    }

    /**
     * @return array<string, mixed>
     */
    private static function comboboxProps(Crawler $crawler): array
    {
        /** @var array<string, mixed> $props */
        $props = json_decode((string) $crawler->filter('#deal-start [data-island="combobox"]')->attr('data-props'), true, flags: \JSON_THROW_ON_ERROR);

        return $props;
    }

    private function assertStarted(Company $company, string $starterId, ?string $package, ?int $amountRappen): string
    {
        self::assertResponseStatusCodeSame(303);
        $row = $this->connection->fetchAssociative('SELECT * FROM crm_deals');
        self::assertIsArray($row);
        self::assertResponseRedirects(self::DEALS.'/'.$row['id']);
        self::assertSame(
            [self::expectedName(ucfirst($package ?? 'deal')), $company->id(), $company->venue()?->id(), $package, $amountRappen, $starterId, $starterId, 'new', null, null, null],
            [$row['name'], $row['company_id'], $row['venue_id'], $row['package'], $row['amount_rappen'], $row['owner_id'], $row['started_by_id'], $row['stage_code'], $row['contract_start_on'], $row['contract_end_on'], $row['expected_close_on']],
        );

        return (string) $row['id'];
    }

    private function assertNoDeal(): void
    {
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM crm_deals'));
    }
}
