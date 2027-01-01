<?php

declare(strict_types=1);

namespace App\Tests\Integration\Billing;

use App\Billing\Adapter\Bexio\BexioConfig;
use App\Billing\Adapter\Bexio\BexioTokenRenewal;
use App\Billing\Exception\BillingNotConfigured;
use App\Tests\Support\Billing\FakeBexio;
use App\Tests\Support\Http\WixImageResponses;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The renewal has a database connection of its own, which sees only committed rows. So these tests commit theirs and
 * delete it in tearDown.
 */
final class BexioTokenRenewalTest extends KernelTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = self::service(Connection::class);
        $this->connection->executeStatement('DELETE FROM billing_settings');
    }

    protected function tearDown(): void
    {
        while ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        $this->connection->executeStatement('DELETE FROM billing_settings');
        parent::tearDown();
    }

    public function test_a_renewal_survives_the_rollback_around_it(): void
    {
        $this->store('-1 minute');
        FakeBexio::login(self::getContainer(), FakeBexio::tokens());

        $this->connection->beginTransaction();
        $token = self::service(BexioConfig::class)->token();
        $this->connection->rollBack();

        self::assertSame('new-access', $token);
        self::assertSame(['new-access', 'new-refresh'], $this->stored());
        self::assertSame('new-access', self::service(BexioConfig::class)->token());
        self::assertCount(1, $this->requests());
    }

    public function test_a_token_that_ends_within_a_minute_is_renewed(): void
    {
        $this->store('+30 seconds');
        FakeBexio::login(self::getContainer(), FakeBexio::tokens());

        self::assertSame('new-access', self::service(BexioConfig::class)->token());
    }

    public function test_whoever_waited_takes_the_token_of_the_other(): void
    {
        $this->store('+1 hour');

        self::assertSame('old-access', self::service(BexioTokenRenewal::class)->renew());
        self::assertSame([], $this->requests());
    }

    public function test_the_row_is_locked_while_bexio_answers(): void
    {
        $this->store('-1 minute');
        $other = DriverManager::getConnection($this->connection->getParams());
        $free = null;
        FakeBexio::login(self::getContainer(), new MockResponse((static function () use ($other, &$free): \Generator {
            $free = $other->fetchOne('SELECT COUNT(*) FROM (SELECT 1 FROM billing_settings FOR UPDATE SKIP LOCKED) AS free');
            yield '{"access_token": "new-access", "expires_in": 3600}';
        })()));

        self::service(BexioTokenRenewal::class)->renew();
        $other->close();

        self::assertSame(0, $free);
        self::assertSame(['new-access', 'old-refresh'], $this->stored());
    }

    public function test_an_ended_connection_never_falls_back_to_the_token(): void
    {
        $this->store('-1 minute');
        $this->connection->executeStatement("UPDATE billing_settings SET api_token = 'pat'");
        FakeBexio::login(self::getContainer(), FakeBexio::loginError('invalid_grant'));

        try {
            self::service(BexioConfig::class)->token();
            self::fail('Nothing was thrown.');
        } catch (BillingNotConfigured $failure) {
            self::assertSame('settings.check.connection_lost', $failure->translationKey);
        }
        self::assertSame(['old-access', 'old-refresh'], $this->stored());
    }

    public function test_the_night_renews_only_an_unused_connection(): void
    {
        FakeBexio::login(self::getContainer(), FakeBexio::tokens());

        $night = $this->night();
        self::assertSame(0, $night->execute([], ['verbosity' => OutputInterface::VERBOSITY_QUIET]));

        $this->store('-6 days');
        self::assertSame(0, $night->execute([], ['verbosity' => OutputInterface::VERBOSITY_QUIET]));
        self::assertSame([], $this->requests());

        $this->connection->executeStatement("UPDATE billing_settings SET oauth_access_token_expires_at = CURRENT_TIMESTAMP - INTERVAL '8 days'");
        self::assertSame(0, $night->execute([], ['verbosity' => OutputInterface::VERBOSITY_QUIET]));
        self::assertSame('', $night->getDisplay());
        self::assertSame(['new-access', 'new-refresh'], $this->stored());
    }

    public function test_the_night_reports_an_ended_connection(): void
    {
        $this->store('-8 days');
        FakeBexio::login(self::getContainer(), FakeBexio::loginError('invalid_grant'));

        $night = $this->night();

        self::assertSame(1, $night->execute([], ['verbosity' => OutputInterface::VERBOSITY_QUIET]));
        self::assertStringContainsString('The connection to the billing system has ended.', $night->getDisplay());
    }

    private function store(string $expires): void
    {
        $this->connection->insert('billing_settings', [
            'system' => 'bexio',
            'oauth_client_id' => 'client',
            'oauth_client_secret' => 'client-secret',
            'oauth_access_token' => 'old-access',
            'oauth_access_token_expires_at' => (new \DateTimeImmutable($expires))->format(\DATE_ATOM),
            'oauth_refresh_token' => 'old-refresh',
            'oauth_connected_at' => '2027-01-01 10:00:00+00',
        ]);
    }

    /**
     * @return array<int, mixed>|false
     */
    private function stored(): array|false
    {
        return $this->connection->fetchNumeric('SELECT oauth_access_token, oauth_refresh_token FROM billing_settings');
    }

    /**
     * @return list<string>
     */
    private function requests(): array
    {
        return self::service(WixImageResponses::class)->requested();
    }

    private function night(): CommandTester
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);

        return new CommandTester((new Application($kernel))->find('app:billing:keep-connection'));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
