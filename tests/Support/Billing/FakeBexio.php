<?php

declare(strict_types=1);

namespace App\Tests\Support\Billing;

use App\Billing\Adapter\Bexio\BexioBillingSystem;
use App\Billing\Adapter\Bexio\BexioClient;
use App\Billing\Adapter\Bexio\BexioConfig;
use App\Billing\Adapter\Bexio\BexioTokenEndpoint;
use App\Billing\Adapter\Bexio\BexioTokenRenewal;
use App\Billing\Adapter\InMemory\InMemoryBillingSystem;
use App\Billing\ReadModel\BillingSettingsRow;
use App\Billing\ValueObject\AccountIds;
use App\Tests\Support\Http\WixImageResponses;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Assert;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Bexio with a memory, for `new MockHttpClient(new FakeBexio(), FakeBexio::URL)`. Written by hand from the
 * specification: it proves our side of the conversation, not Bexio's.
 */
final class FakeBexio
{
    public const string URL = 'https://bexio.test';
    public const string TOKEN_URL = 'https://auth.bexio.com/realms/bexio/protocol/openid-connect/token';
    public const array IDS = [
        'user_id' => 3,
        'language_id' => 1,
        'bank_account_id' => 1,
        'currency_id' => 1,
        'payment_type_id' => 4,
        'account_id' => 101,
        'tax_id' => 17,
    ];

    /** @var array<int, array<string, mixed>> */
    private array $contacts = [];

    /** @var array<int, array<string, mixed>> */
    private array $invoices = [];

    private int $lastInvoiceId = 870;

    /**
     * @param array<string, ?int> $ids overrides of IDS
     */
    public static function adapter(HttpClientInterface $http, string $token = 'test-token', array $ids = [], ClockInterface $clock = new MockClock()): BexioBillingSystem
    {
        $config = new BexioConfig(static fn (): BillingSettingsRow => new BillingSettingsRow(
            '' === $token ? null : $token,
            null,
            AccountIds::fromArray([...self::IDS, ...$ids]),
        ), self::renewal($clock));

        return new BexioBillingSystem(new BexioClient($http, $config, $clock), $config);
    }

    /**
     * For a config without a connection, or with a fresh one: it has no database to renew in.
     */
    public static function renewal(ClockInterface $clock = new MockClock(), HttpClientInterface $auth = new MockHttpClient([])): BexioTokenRenewal
    {
        return new BexioTokenRenewal(DriverManager::getConnection(['driver' => 'pdo_pgsql']), new BexioTokenEndpoint($auth, $clock), $clock);
    }

    /**
     * Answers the login server's token endpoint in turn; the last response answers every later request.
     */
    public static function login(ContainerInterface $container, MockResponse ...$responses): void
    {
        $transport = $container->get(WixImageResponses::class);
        Assert::assertInstanceOf(WixImageResponses::class, $transport);
        $transport->url(self::TOKEN_URL, ...$responses);
    }

    /**
     * @param array<string, mixed> $changes null removes a field
     */
    public static function tokens(array $changes = []): MockResponse
    {
        return self::json(array_filter([
            'access_token' => 'new-access',
            'expires_in' => 3600,
            'refresh_token' => 'new-refresh',
            'token_type' => 'Bearer',
            ...$changes,
        ], static fn (mixed $value): bool => null !== $value));
    }

    public static function loginError(string $error, int $status = 400): MockResponse
    {
        return self::json(['error' => $error, 'error_description' => 'Something with secret-test-token'], $status);
    }

    /**
     * Puts the real adapter in the place of the in-memory one and answers its check. Call it before
     * anything asks the container for the port.
     */
    public static function connect(ContainerInterface $container): void
    {
        $responses = $container->get(WixImageResponses::class);
        Assert::assertInstanceOf(WixImageResponses::class, $responses);
        foreach (self::lookups() as $request => $body) {
            $responses->url('https://api.bexio.com'.substr($request, \strlen('GET ')), self::json($body));
        }

        $container->set(InMemoryBillingSystem::class, $container->get(BexioBillingSystem::class));
    }

    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(string $method, string $url, array $options): MockResponse
    {
        $request = $method.' '.substr($url, \strlen(self::URL));
        $body = \is_string($options['body'] ?? null) && '' !== $options['body'] ? json_decode($options['body'], true, flags: \JSON_THROW_ON_ERROR) : [];
        \assert(\is_array($body));

        $lookup = self::lookups()[$request] ?? null;
        if (null !== $lookup) {
            return self::json($lookup);
        }

        if (1 === preg_match('~^(GET|POST|DELETE) /2\.0/(contact|kb_invoice)/(\d+)(/issue|/send|/cancel|/pdf|/payment)?$~', $request, $match)) {
            return $this->record($match[1], $match[2], (int) $match[3], $match[4] ?? '', $body);
        }

        return match ($request) {
            'POST /2.0/contact/search' => self::json(self::search($this->contacts, $body)),
            'POST /2.0/contact' => $this->storeContact(\count($this->contacts) + 1, $body, 201),
            'POST /2.0/kb_invoice/search?order_by=id_asc',
            'POST /2.0/kb_invoice/search?order_by=id_asc&limit=2000' => self::json(self::search($this->invoices, $body)),
            'POST /2.0/kb_invoice' => $this->createInvoice($body),
            default => throw new \LogicException('FakeBexio does not know '.$request),
        };
    }

    /**
     * @return array<string, array<array-key, mixed>>
     */
    private static function lookups(): array
    {
        return [
            'GET /3.0/users/me' => ['id' => 3, 'firstname' => 'Eva', 'lastname' => 'Beispiel', 'email' => 'eva@firma.test'],
            'GET /2.0/company_profile' => [['id' => 1, 'name' => 'Firma Test GmbH']],
            'GET /3.0/taxes?scope=active&types=sales_tax' => [['id' => 17, 'name' => 'lib.model.tax.ch', 'display_name' => '8.1% Umsatz', 'value' => 8.1]],
            'GET /2.0/accounts' => [
                ['id' => 77, 'account_no' => '1020', 'name' => 'Bank', 'account_type' => 3, 'is_active' => true],
                ['id' => 100, 'account_no' => '3000', 'name' => 'Alt', 'account_type' => 1, 'is_active' => false],
                ['id' => 101, 'account_no' => '3400', 'name' => 'Dienstleistungserlöse', 'account_type' => 1, 'is_active' => true],
            ],
            'GET /3.0/banking/accounts' => [['id' => 1, 'name' => 'Hauptkonto', 'iban_nr' => 'CH9300762011623852957']],
            'GET /2.0/payment_type' => [['id' => 4, 'name' => 'Überweisung']],
            'GET /3.0/currencies' => [['id' => 1, 'name' => 'CHF'], ['id' => 2, 'name' => 'EUR']],
            'GET /2.0/language' => [['id' => 1, 'name' => 'Deutsch', 'iso_639_1' => 'de']],
        ];
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private function record(string $method, string $kind, int $id, string $action, array $body): MockResponse
    {
        $record = ('contact' === $kind ? $this->contacts : $this->invoices)[$id] ?? null;
        if (null === $record) {
            return self::json(['error_code' => 404, 'message' => 'Not found'], 404);
        }

        if ('contact' === $kind && 'POST' === $method && '' === $action) {
            return $this->storeContact($id, $body, 200);
        }

        if ('kb_invoice' === $kind && 'POST' === $method && '' !== $action) {
            $status = ['/issue' => 8, '/cancel' => 19][$action] ?? null;
            if (null !== $status) {
                $this->invoices[$id]['kb_item_status_id'] = $status;
            }

            return self::json(['success' => true]);
        }

        if ('kb_invoice' === $kind && 'DELETE' === $method && '' === $action) {
            unset($this->invoices[$id]);

            return self::json(['success' => true]);
        }

        if ('GET' === $method && '/pdf' === $action) {
            return self::json(['name' => 'document.pdf', 'size' => 9, 'mime' => 'application/pdf', 'content' => base64_encode("%PDF-1.4\n")]);
        }

        if ('GET' === $method && '/payment' === $action) {
            return self::json([]);
        }

        return 'GET' === $method && '' === $action ? self::json($record) : throw new \LogicException('FakeBexio does not know this request.');
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private function storeContact(int $id, array $body, int $status): MockResponse
    {
        $street = $body['street_name'] ?? null;
        \assert(\is_string($street));

        return self::json($this->contacts[$id] = [
            'id' => $id,
            'contact_type_id' => $body['contact_type_id'] ?? null,
            'name_1' => $body['name_1'] ?? null,
            'name_2' => $body['name_2'] ?? null,
            'address' => $street,
            'street_name' => $street,
            'house_number' => null,
            'postcode' => $body['postcode'] ?? null,
            'city' => $body['city'] ?? null,
            'mail' => $body['mail'] ?? null,
            'updated_at' => '2027-01-04 09:12:00',
        ], $status);
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private function createInvoice(array $body): MockResponse
    {
        if (!isset($this->contacts[$body['contact_id']])) {
            return self::json(['error_code' => 422, 'message' => 'The contact does not exist'], 422);
        }

        $net = 0.0;
        foreach ($body['positions'] as $position) {
            $net += (float) $position['amount'] * (float) $position['unit_price'];
        }
        $total = number_format(round($net * 1.081 * 20) / 20, 6, '.', '');
        $id = ++$this->lastInvoiceId;

        return self::json($this->invoices[$id] = [
            'id' => $id,
            'document_nr' => \sprintf('RE-%05d', $id),
            'total_gross' => number_format($net, 6, '.', ''),
            'total' => $total,
            'total_received_payments' => '0.000000',
            'total_remaining_payments' => $total,
            'is_valid_from' => $body['is_valid_from'],
            'is_valid_to' => $body['is_valid_to'],
            'kb_item_status_id' => 7,
            'api_reference' => $body['api_reference'],
        ], 201);
    }

    /**
     * @param array<int, array<string, mixed>> $records
     * @param array<array-key, mixed>          $conditions
     *
     * @return list<array<string, mixed>>
     */
    private static function search(array $records, array $conditions): array
    {
        return array_values(array_filter($records, static function (array $record) use ($conditions): bool {
            foreach ($conditions as $condition) {
                $value = mb_strtolower((string) $record[$condition['field']]);
                $term = mb_strtolower($condition['value']);
                $matches = match ($condition['criteria']) {
                    'like' => str_contains($value, $term),
                    '>=' => (int) $value >= (int) $term,
                    default => $value === $term,
                };
                if (!$matches) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private static function json(array $body, int $status = 200): MockResponse
    {
        return new MockResponse(json_encode($body, \JSON_THROW_ON_ERROR), ['http_code' => $status]);
    }
}
