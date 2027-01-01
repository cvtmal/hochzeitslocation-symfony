<?php

declare(strict_types=1);

namespace App\Tests\Application\Billing;

use App\Admin\ValueObject\AdminRole;
use App\Billing\Command\SaveBillingSettings;
use App\Billing\ValueObject\AccountIds;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Billing\FakeBexio;
use App\Tests\Support\Http\WixImageResponses;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\Response\MockResponse;
use Zenstruck\Foundry\Test\Factories;

/**
 * «Einstellungen» → «Bexio» (S34): the form, the check, and the admin gate.
 */
final class BillingSettingsScreenTest extends WebTestCase
{
    use AdminSession;
    use Factories;

    private const string PAGE = '/admin/bexio';
    private const string CHECK = '/admin/bexio/pruefen';
    private const array LABELS = ['Benutzer', 'Sprache', 'Bankkonto', 'Währung', 'Zahlungsart', 'Ertragskonto', 'MWST-Satz'];

    public function test_an_admin_saves_the_settings_and_reads_the_token_back(): void
    {
        $this->logInAs();

        $this->save(['apiToken' => " test-token\r\n", 'user_id' => '3', 'tax_id' => '17']);

        self::assertResponseRedirects(self::PAGE, 303);
        $crawler = $this->client->followRedirect();
        self::assertSame('Die Einstellungen sind gespeichert.', trim($crawler->filter('.toast')->text()));
        self::assertSame('test-token', $crawler->filter('#billing_settings_apiToken')->text());
        self::assertSame('3', $crawler->filter('#billing_settings_user_id')->attr('value'));
        self::assertStringContainsString('Gespeichert am ', $crawler->filter('form.form')->text());
        self::assertSame(['bexio', 'test-token', 3, null, 17], $this->connection->fetchNumeric('SELECT system, api_token, user_id, language_id, tax_id FROM billing_settings'));

        $audit = $this->connection->fetchAllAssociative("SELECT * FROM admin_audit_log WHERE subject_type = 'billing_settings'");
        self::assertCount(1, $audit);
        self::assertSame(['changed' => ['api_token', 'user_id', 'tax_id']], json_decode((string) $audit[0]['changes'], true, flags: \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('test-token', json_encode($audit, \JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('refusedValues')]
    public function test_a_refused_value_leaves_the_row_as_it_was(array $values, string $field, string $message): void
    {
        $this->logInAs();
        $this->store(new AccountIds(userId: 3));

        $this->save($values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#billing_settings_'.$field.'_error', $message);
        self::assertSame(['test-token', 3], $this->connection->fetchNumeric('SELECT api_token, user_id FROM billing_settings'));
    }

    /**
     * @return iterable<string, array{array<string, string>, string, string}>
     */
    public static function refusedValues(): iterable
    {
        yield 'a space in the token' => [['apiToken' => 'test token'], 'apiToken', 'Der Token enthält ein Leerzeichen'];
        yield 'a token that is too long' => [['apiToken' => str_repeat('a', 4097)], 'apiToken', 'höchstens 4096 Zeichen'];
        yield 'an id of 0' => [['user_id' => '0'], 'user_id', 'Bitte eine ganze Zahl ab 1 eingeben.'];
        yield 'an id beyond the column' => [['user_id' => '2147483648'], 'user_id', 'Bitte eine ganze Zahl ab 1 eingeben.'];
    }

    public function test_an_unchanged_save_leaves_no_audit_row(): void
    {
        $this->logInAs();
        $this->store(new AccountIds(userId: 3));
        $before = $this->auditRows();

        $this->save([]);

        self::assertResponseRedirects(self::PAGE, 303);
        self::assertSame($before, $this->auditRows());
    }

    public function test_a_mitarbeiter_sees_no_link_and_is_refused(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->request('GET', '/admin');
        self::assertNotContains('Bexio', $crawler->filter('.sidebar__label')->each(static fn (Crawler $label): string => $label->text()));

        foreach ([['GET', self::PAGE], ['POST', self::PAGE], ['GET', self::CHECK]] as [$method, $url]) {
            $this->client->request($method, $url);
            self::assertResponseStatusCodeSame(403, $method.' '.$url);
        }
    }

    public function test_the_check_without_a_token_asks_for_one_and_sends_nothing(): void
    {
        FakeBexio::connect(self::getContainer());
        $this->logInAs();

        $this->client->request('GET', self::CHECK);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.form-error', 'Bexio ist noch nicht eingerichtet.');
        self::assertSame([], $this->responses()->requested());
    }

    public function test_the_check_offers_the_ids_and_is_ready_once_they_are_saved(): void
    {
        FakeBexio::connect(self::getContainer());
        $this->logInAs();
        $this->store(AccountIds::fromArray([...FakeBexio::IDS, 'currency_id' => null, 'tax_id' => 99]));

        $crawler = $this->client->request('GET', self::CHECK);

        self::assertResponseIsSuccessful();
        $result = $crawler->filter('section.card')->text();
        self::assertStringContainsString('Verbunden mit Firma Test GmbH als Eva Beispiel.', $result);
        self::assertStringContainsString('Wähle noch aus und speichere: Währung, MWST-Satz.', $result);
        self::assertSame(['Client-ID', 'Client-Secret', 'Token', ...self::LABELS], $crawler->filter('form.form label')->each(static fn (Crawler $label): string => $label->text()));
        self::assertCount(7, $crawler->filter('form.form select'));
        self::assertSame(['Bitte wählen', 'CHF (1)', 'EUR (2)'], $crawler->filter('#billing_settings_currency_id option')->each(static fn (Crawler $option): string => $option->text()));
        self::assertSame('3', $crawler->filter('#billing_settings_user_id option[selected]')->attr('value'));
        self::assertCount(0, $crawler->filter('#billing_settings_tax_id option[selected][value!=""]'));

        $this->client->submit($crawler->selectButton('Speichern')->form(), ['billing_settings[currency_id]' => '1', 'billing_settings[tax_id]' => '17']);

        self::assertResponseRedirects(self::PAGE, 303);
        self::assertSame(['test-token', 3, 1, 17], $this->connection->fetchNumeric('SELECT api_token, user_id, currency_id, tax_id FROM billing_settings'));

        $crawler = $this->client->request('GET', self::CHECK);
        self::assertStringContainsString('Alles ist eingerichtet.', $crawler->filter('section.card')->text());
    }

    #[DataProvider('failedChecks')]
    public function test_a_failed_check_says_why(int $status, string $message): void
    {
        FakeBexio::connect(self::getContainer());
        $this->responses()->url('https://api.bexio.com/3.0/users/me', new MockResponse('{}', ['http_code' => $status]));
        $this->logInAs();
        $this->store(new AccountIds());

        $crawler = $this->client->request('GET', self::CHECK);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString($message, $crawler->filter('.form-error')->text());
        self::assertSame('test-token', $crawler->filter('#billing_settings_apiToken')->text());
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function failedChecks(): iterable
    {
        yield 'token refused' => [401, 'Bexio nimmt den Token nicht an.'];
        yield 'right missing' => [403, 'Dem Token fehlt ein Recht.'];
        yield 'request refused' => [404, 'Bexio hat die Anfrage abgelehnt.'];
        yield 'unavailable' => [503, 'Bexio antwortet gerade nicht.'];
    }

    /**
     * @param array<string, string> $values by field name
     */
    private function save(array $values): void
    {
        $crawler = $this->client->request('GET', self::PAGE);
        self::assertResponseIsSuccessful();

        $fields = [];
        foreach ($values as $name => $value) {
            $fields['billing_settings['.$name.']'] = $value;
        }
        $this->client->submit($crawler->selectButton('Speichern')->form(), $fields);
    }

    private function store(AccountIds $ids): void
    {
        $this->dispatch(new SaveBillingSettings('test-token', $ids, ['api_token']));
    }

    private function auditRows(): int
    {
        return (int) $this->connection->fetchOne("SELECT count(*) FROM admin_audit_log WHERE subject_type = 'billing_settings'");
    }

    private function responses(): WixImageResponses
    {
        $responses = self::getContainer()->get(WixImageResponses::class);
        self::assertInstanceOf(WixImageResponses::class, $responses);

        return $responses;
    }
}
