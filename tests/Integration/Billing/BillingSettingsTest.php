<?php

declare(strict_types=1);

namespace App\Tests\Integration\Billing;

use App\Billing\Command\SaveBillingSettings;
use App\Billing\ReadModel\BillingSettingsQuery;
use App\Billing\ReadModel\BillingSettingsRow;
use App\Billing\ValueObject\AccountIds;
use App\Tests\Support\Admin\RollsBackDatabase;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;

final class BillingSettingsTest extends KernelTestCase
{
    use RollsBackDatabase;

    public function test_without_a_row_nothing_is_set(): void
    {
        self::assertEquals(new BillingSettingsRow(), $this->current());
    }

    public function test_the_first_save_creates_the_row_and_the_next_one_changes_it(): void
    {
        $this->save('test-token', new AccountIds(3, 1, 2, 4, 5, 101, 17));

        $stored = $this->current();
        self::assertSame('test-token', $stored->apiToken);
        self::assertNotNull($stored->apiTokenStoredAt);
        self::assertEquals(new AccountIds(3, 1, 2, 4, 5, 101, 17), $stored->ids);

        $this->save('test-token-2', new AccountIds(userId: 8));

        self::assertSame('test-token-2', $this->current()->apiToken);
        self::assertEquals(new AccountIds(userId: 8), $this->current()->ids);
        self::assertSame(1, $this->connection->fetchOne('SELECT COUNT(*) FROM billing_settings'));
    }

    public function test_the_date_belongs_to_the_token(): void
    {
        $this->save('test-token', new AccountIds());
        $this->connection->executeStatement("UPDATE billing_settings SET api_token_stored_at = '2026-12-01 10:00:00+00'");
        $this->em->clear();

        $this->save('test-token', new AccountIds(userId: 3));
        self::assertSame('2026-12-01', $this->current()->apiTokenStoredAt?->format('Y-m-d'));

        $this->save('test-token-2', new AccountIds(userId: 3));
        self::assertGreaterThan(new \DateTimeImmutable('-1 hour'), $this->current()->apiTokenStoredAt);

        $this->save(null, new AccountIds(userId: 3));
        self::assertNull($this->current()->apiToken);
        self::assertNull($this->current()->apiTokenStoredAt);
    }

    public function test_the_audit_log_names_what_changed_and_never_the_token(): void
    {
        $this->save('test-token', new AccountIds(userId: 3), ['api_token', 'user_id']);

        $rows = $this->connection->fetchAllAssociative("SELECT * FROM admin_audit_log WHERE subject_type = 'billing_settings' AND subject_id = 'bexio'");

        self::assertCount(1, $rows);
        self::assertSame(['changed' => ['api_token', 'user_id']], json_decode((string) $rows[0]['changes'], true, flags: \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('test-token', json_encode($rows[0], \JSON_THROW_ON_ERROR));
    }

    #[DataProvider('refusedRows')]
    public function test_the_table_refuses(string $system, int $userId, string $constraint): void
    {
        $this->expectException(DriverException::class);
        $this->expectExceptionMessage($constraint);

        $this->connection->insert('billing_settings', ['system' => $system, 'user_id' => $userId]);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function refusedRows(): iterable
    {
        yield 'another system' => ['other', 3, 'chk_billing_settings_system'];
        yield 'an id below 1' => ['bexio', 0, 'chk_billing_settings_ids'];
    }

    /**
     * @param list<string> $changed
     */
    private function save(?string $token, AccountIds $ids, array $changed = ['api_token']): void
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new SaveBillingSettings($token, $ids, $changed));
    }

    private function current(): BillingSettingsRow
    {
        return (new BillingSettingsQuery($this->connection))->current();
    }
}
