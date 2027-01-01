<?php

declare(strict_types=1);

namespace App\Tests\Application\Billing;

use App\Admin\ValueObject\AdminRole;
use App\Billing\Command\ConnectBilling;
use App\Billing\Command\SaveBillingSettings;
use App\Billing\ValueObject\AccountIds;
use App\Billing\ValueObject\ConnectionTokens;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Billing\FakeBexio;
use App\Tests\Support\Http\WixImageResponses;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

/**
 * «Mit Bexio verbinden»: out to Bexio, back over the public page, and into the settings.
 */
final class BillingConnectionTest extends WebTestCase
{
    use AdminSession;
    use ClockSensitiveTrait;
    use Factories;

    private const string PAGE = '/admin/bexio';
    private const string START = '/admin/bexio/verbinden';
    private const string FINISH = '/admin/bexio/verbinden/abschluss';
    private const string END = '/admin/bexio/trennen';
    private const string RETURN = 'http://localhost/bexio/verbunden';

    public function test_an_admin_connects_and_ends_the_connection(): void
    {
        $login = FakeBexio::tokens();
        FakeBexio::login(self::getContainer(), $login);
        $this->logInAs();

        $crawler = $this->client->request('GET', self::PAGE);
        self::assertSelectorTextSame('code', self::RETURN);
        self::assertCount(0, $crawler->selectLink('Mit Bexio verbinden'));

        $this->client->submit($crawler->selectButton('Speichern')->form(), ['billing_settings[clientId]' => 'client', 'billing_settings[clientSecret]' => 'client-secret']);
        $crawler = $this->client->followRedirect();
        self::assertSame('client-secret', $crawler->filter('#billing_settings_clientSecret')->attr('value'));

        $this->client->click($crawler->selectLink('Mit Bexio verbinden')->link());
        $query = $this->queryOfTheLogin();
        self::assertSame(['code', 'client', self::RETURN, 'S256'], [$query['response_type'], $query['client_id'], $query['redirect_uri'], $query['code_challenge_method']]);
        self::assertContains('offline_access', explode(' ', $query['scope']));

        $crawler = $this->client->request('GET', self::RETURN.'?'.http_build_query(['state' => $query['state'], 'session_state' => 'x', 'iss' => 'y', 'code' => 'a&b"c']));
        self::assertResponseIsSuccessful();
        $next = $crawler->selectLink('Weiter')->attr('href');
        self::assertIsString($next);
        self::assertSame('0; url='.$next, $crawler->filter('meta[http-equiv=refresh]')->attr('content'));
        self::assertStringNotContainsString('session_state', $next);

        $this->client->request('GET', $next);
        self::assertResponseRedirects(self::PAGE, 303);
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'Die Website ist mit Bexio verbunden.');
        self::assertSelectorTextContains('section.card', 'Verbunden seit ');
        self::assertStringNotContainsString('new-access', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('new-refresh', (string) $this->client->getResponse()->getContent());

        $sent = $login->getRequestOptions()['body'];
        self::assertIsString($sent);
        parse_str($sent, $sent);
        self::assertSame('a&b"c', $sent['code']);
        self::assertSame(self::RETURN, $sent['redirect_uri']);
        self::assertIsString($sent['code_verifier']);
        self::assertSame($query['code_challenge'], rtrim(strtr(base64_encode(hash('sha256', $sent['code_verifier'], true)), '+/', '-_'), '='));
        self::assertSame(['new-access', 'new-refresh'], $this->tokens());

        $this->client->submit($crawler->selectButton('Verbindung trennen')->form());
        self::assertResponseRedirects(self::PAGE, 303);
        self::assertSame([null, null], $this->tokens());

        $audit = $this->connection->fetchFirstColumn("SELECT changes FROM admin_audit_log WHERE subject_type = 'billing_settings' ORDER BY id");
        self::assertEqualsCanonicalizing(
            [['changed' => ['client_id', 'client_secret']], ['connection' => 'connected'], ['connection' => 'disconnected']],
            array_map(static fn (mixed $changes): mixed => json_decode((string) $changes, true, flags: \JSON_THROW_ON_ERROR), $audit),
        );
    }

    public function test_a_state_works_once_and_only_if_it_is_ours(): void
    {
        FakeBexio::login(self::getContainer(), FakeBexio::tokens());
        $this->logInAs();
        $this->storeClient();

        $this->finish(['state' => 'x', 'code' => 'the-code']);
        $this->assertRefused('Der Versuch ist abgelaufen.');

        $this->client->request('GET', self::START);
        $state = $this->queryOfTheLogin()['state'];
        $this->finish(['state' => 'x', 'code' => 'the-code']);
        $this->assertRefused('Der Versuch ist abgelaufen.');
        $this->finish(['state' => $state, 'code' => 'the-code']);
        $this->assertRefused('Der Versuch ist abgelaufen.');
        self::assertSame([], $this->requests());
    }

    public function test_a_state_ends_after_ten_minutes(): void
    {
        $clock = self::mockTime('now');
        $this->logInAs();
        $this->storeClient();

        $this->client->request('GET', self::START);
        $state = $this->queryOfTheLogin()['state'];
        $clock->sleep(601);
        $this->finish(['state' => $state, 'code' => 'the-code']);

        $this->assertRefused('Der Versuch ist abgelaufen.');
    }

    public function test_a_refusal_at_bexio_connects_nothing(): void
    {
        $this->logInAs();
        $this->storeClient();

        $this->client->request('GET', self::START);
        $this->finish(['state' => $this->queryOfTheLogin()['state'], 'error' => 'access_denied']);

        $this->assertRefused('Bexio hat die Verbindung nicht erlaubt.');
    }

    #[DataProvider('failedLogins')]
    public function test_a_failed_exchange_says_why(string $error, int $status, string $message): void
    {
        FakeBexio::login(self::getContainer(), FakeBexio::loginError($error, $status));
        $this->logInAs();
        $this->storeClient();

        $this->client->request('GET', self::START);
        $this->finish(['state' => $this->queryOfTheLogin()['state'], 'code' => 'the-code']);

        $this->assertRefused($message);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function failedLogins(): iterable
    {
        yield 'code refused' => ['invalid_grant', 400, 'Bexio hat die Anfrage abgelehnt: invalid_grant'];
        yield 'wrong secret' => ['unauthorized_client', 401, 'Bexio nimmt Client-ID oder Client-Secret nicht an.'];
        yield 'down' => ['server_error', 500, 'Bexio antwortet gerade nicht.'];
    }

    public function test_without_a_client_nobody_is_sent_to_bexio(): void
    {
        $this->logInAs();

        $this->client->request('GET', self::START);

        $this->assertRefused('Speichere zuerst Client-ID und Client-Secret.');
    }

    public function test_another_client_id_ends_the_connection_and_another_secret_does_not(): void
    {
        $this->logInAs();
        $this->storeClient();
        $this->dispatch(new ConnectBilling(new ConnectionTokens('access', new \DateTimeImmutable('+1 hour'), 'refresh')));

        $this->dispatch(new SaveBillingSettings(null, new AccountIds(), ['client_secret'], 'client', 'other-secret'));
        self::assertSame(['access', 'refresh'], $this->tokens());

        $this->dispatch(new SaveBillingSettings(null, new AccountIds(), ['client_id'], 'other-client', 'other-secret'));
        self::assertSame([null, null], $this->tokens());
    }

    public function test_ending_needs_the_form(): void
    {
        $this->logInAs();
        $this->storeClient();
        $this->dispatch(new ConnectBilling(new ConnectionTokens('access', new \DateTimeImmutable('+1 hour'), 'refresh')));

        $this->client->request('POST', self::END);

        self::assertResponseRedirects(self::PAGE, 303);
        self::assertSame(['access', 'refresh'], $this->tokens());
    }

    public function test_a_mitarbeiter_is_refused(): void
    {
        $this->logInAs(AdminRole::Editor);

        foreach ([['GET', self::START], ['GET', self::FINISH], ['POST', self::END]] as [$method, $url]) {
            $this->client->request($method, $url);
            self::assertResponseStatusCodeSame(403, $method.' '.$url);
        }
    }

    public function test_the_way_back_takes_any_parameters(): void
    {
        $crawler = $this->client->request('GET', self::RETURN.'?code[]=x&state=%FF&error=access_denied');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
        self::assertSame(self::FINISH.'?error=access_denied', $crawler->selectLink('Weiter')->attr('href'));
    }

    /**
     * @param array<string, string> $query
     */
    private function finish(array $query): void
    {
        $this->client->request('GET', self::FINISH.'?'.http_build_query($query));
    }

    private function assertRefused(string $message): void
    {
        self::assertResponseRedirects(self::PAGE, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', $message);
        self::assertNotSame('new-access', $this->tokens()[0] ?? null);
    }

    /**
     * @return array<string, string>
     */
    private function queryOfTheLogin(): array
    {
        $url = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('https://auth.bexio.com/realms/bexio/protocol/openid-connect/auth?', $url);
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        $strings = [];
        foreach ($query as $name => $value) {
            self::assertIsString($value);
            $strings[(string) $name] = $value;
        }

        return $strings;
    }

    private function storeClient(): void
    {
        $this->dispatch(new SaveBillingSettings(null, new AccountIds(), ['client_id', 'client_secret'], 'client', 'client-secret'));
    }

    /**
     * @return array<int, mixed>|false
     */
    private function tokens(): array|false
    {
        return $this->connection->fetchNumeric('SELECT oauth_access_token, oauth_refresh_token FROM billing_settings');
    }

    /**
     * @return list<string>
     */
    private function requests(): array
    {
        $responses = self::getContainer()->get(WixImageResponses::class);
        self::assertInstanceOf(WixImageResponses::class, $responses);

        return $responses->requested();
    }
}
