<?php

declare(strict_types=1);

namespace App\Tests\Unit\Billing;

use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\InvoiceDraft;
use App\Shared\Exception\DomainException;
use App\Tests\Support\Billing\FakeBexio;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * What a failure of Bexio means for a caller of the port.
 */
final class BexioErrorsTest extends TestCase
{
    private const string TOKEN = 'secret-test-token';
    private const string INVOICE = '{"id": 871, "document_nr": "RE-00871", "total": "529.70", "total_received_payments": "0.00", "total_remaining_payments": "529.70", "is_valid_from": "2027-01-04", "is_valid_to": "2027-02-03", "kb_item_status_id": 8}';

    /**
     * @param class-string<DomainException> $exception
     * @param list<MockResponse>            $responses
     */
    #[DataProvider('failedReads')]
    public function test_a_failed_read(string $exception, string $message, array $responses): void
    {
        $http = new MockHttpClient($responses, FakeBexio::URL);

        $caught = self::failure(static fn () => FakeBexio::adapter($http, self::TOKEN)->invoice('871'));

        self::assertInstanceOf($exception, $caught);
        self::assertStringContainsString($message, $caught->getMessage());
        self::assertSame(\count($responses), $http->getRequestsCount());
    }

    /**
     * @return iterable<string, array{class-string<DomainException>, string, list<MockResponse>}>
     */
    public static function failedReads(): iterable
    {
        yield '401' => [BillingNotConfigured::class, 'refused the token', [self::http(401)]];
        yield '403' => [BillingNotConfigured::class, 'lacks a right', [self::http(403)]];

        yield '500' => [BillingUnavailable::class, 'HTTP 500', [self::http(500)]];
        yield '503' => [BillingUnavailable::class, 'HTTP 503', [self::http(503)]];
        yield 'redirect' => [BillingUnavailable::class, 'HTTP 302', [self::http(302)]];
        yield 'timeout' => [BillingUnavailable::class, 'No answer', [new MockResponse('', ['error' => 'timeout'])]];
        yield 'not JSON' => [BillingUnavailable::class, 'not readable', [new MockResponse('<html>')]];
        yield 'missing field' => [BillingUnavailable::class, '"document_nr"', [new MockResponse('{"id": 871, "kb_item_status_id": 8}')]];
        yield 'unknown state' => [BillingUnavailable::class, 'unknown status 99', [new MockResponse(str_replace('"kb_item_status_id": 8', '"kb_item_status_id": 99', self::INVOICE))]];
        yield '429 without a reset' => [BillingUnavailable::class, 'Too many requests', [self::http(429)]];
        yield '429 with a long reset' => [BillingUnavailable::class, 'Too many requests', [self::tooMany(30)]];
        yield '429 twice' => [BillingUnavailable::class, 'Too many requests', [self::tooMany(2), self::tooMany(2)]];

        yield '400' => [BillingRequestRefused::class, 'Bad field', [self::http(400, '{"error_code": 400, "message": "Bad field"}')]];
        yield '422 with a list of errors' => [BillingRequestRefused::class, 'refused the request: Not saved: mail: Invalid address. Something else.', [self::http(422, '{"error_code": 422, "message": "Not saved:", "errors": ["mail: Invalid address.", "Something else."]}')]];
        yield '422 with errors by field' => [BillingRequestRefused::class, 'refused the request: Not saved: mail: Invalid address. city: Too long.', [self::http(422, '{"error_code": 422, "message": "Not saved:", "errors": {"mail": ["Invalid address."], "city": {"0": "Too long."}}}')]];
        yield '422 with errors only' => [BillingRequestRefused::class, 'refused the request: Invalid.', [self::http(422, '{"errors": "Invalid."}')]];
        yield '404' => [BillingRequestRefused::class, 'not in the billing system any more', [self::http(404)]];
        yield '409 without a message' => [BillingRequestRefused::class, 'HTTP 409', [self::http(409)]];
    }

    public function test_a_long_message_of_bexio_is_cut(): void
    {
        $http = new MockHttpClient([self::http(422, json_encode(['error_code' => 422, 'message' => str_repeat('ä', 600)], \JSON_THROW_ON_ERROR))], FakeBexio::URL);

        $caught = self::failure(static fn () => FakeBexio::adapter($http, self::TOKEN)->invoice('871'));

        self::assertInstanceOf(BillingRequestRefused::class, $caught);
        self::assertSame(500, mb_substr_count($caught->getMessage(), 'ä'));
    }

    public function test_a_short_rate_limit_is_waited_for_once(): void
    {
        $clock = new MockClock('2027-01-04 10:00:00');
        $http = new MockHttpClient([self::tooMany(2), new MockResponse(self::INVOICE)], FakeBexio::URL);

        $invoice = FakeBexio::adapter($http, self::TOKEN, clock: $clock)->invoice('871');

        self::assertSame('RE-00871', $invoice->number);
        self::assertSame(2, $http->getRequestsCount());
        self::assertSame('10:00:02', $clock->now()->format('H:i:s'));
    }

    public function test_an_action_that_bexio_does_not_confirm_is_refused(): void
    {
        $http = new MockHttpClient([new MockResponse('{"success": false}')], FakeBexio::URL);

        $caught = self::failure(static fn () => FakeBexio::adapter($http, self::TOKEN)->issue('871'));

        self::assertInstanceOf(BillingRequestRefused::class, $caught);
        self::assertSame(1, $http->getRequestsCount());
    }

    public function test_a_reference_that_is_not_an_id_sends_nothing(): void
    {
        $http = new MockHttpClient([], FakeBexio::URL);

        $caught = self::failure(static fn () => FakeBexio::adapter($http, self::TOKEN)->invoice('../contact/1'));

        self::assertInstanceOf(BillingRequestRefused::class, $caught);
        self::assertSame(0, $http->getRequestsCount());
    }

    public function test_without_a_token_nothing_is_sent(): void
    {
        $http = new MockHttpClient([], FakeBexio::URL);

        $caught = self::failure(static fn () => FakeBexio::adapter($http, '')->invoice('871'));

        self::assertInstanceOf(BillingNotConfigured::class, $caught);
        self::assertStringContainsString('api_token', $caught->getMessage());
        self::assertSame(0, $http->getRequestsCount());
    }

    /**
     * @param array<string, ?int> $ids
     */
    #[DataProvider('incompleteConfigurations')]
    public function test_a_draft_names_every_missing_variable_and_sends_nothing(string $token, array $ids, string $missing): void
    {
        $http = new MockHttpClient([], FakeBexio::URL);
        $day = new \DateTimeImmutable('2027-01-04');

        $caught = self::failure(static fn () => FakeBexio::adapter($http, $token, $ids)->createDraft(new InvoiceDraft('212', new CustomerDetails('Test AG', 'Seeweg 5', '3700', 'Spiez', null), 'deal-1', 'Titel', [], $day, $day)));

        self::assertInstanceOf(BillingNotConfigured::class, $caught);
        self::assertStringContainsString('set '.$missing.'.', $caught->getMessage());
        self::assertSame(0, $http->getRequestsCount());
    }

    /**
     * @return iterable<string, array{string, array<string, ?int>, string}>
     */
    public static function incompleteConfigurations(): iterable
    {
        yield 'two ids' => [self::TOKEN, ['currency_id' => null, 'tax_id' => null], 'currency_id, tax_id'];
        yield 'token and id' => ['', ['user_id' => null], 'api_token, user_id'];
    }

    /**
     * @param \Closure(): mixed $call
     */
    private static function failure(\Closure $call): DomainException
    {
        try {
            $call();
        } catch (DomainException $exception) {
            self::assertStringNotContainsString(self::TOKEN, $exception->getMessage());

            return $exception;
        }

        self::fail('The call did not fail.');
    }

    private static function http(int $status, string $body = ''): MockResponse
    {
        return new MockResponse($body, ['http_code' => $status]);
    }

    private static function tooMany(int $reset): MockResponse
    {
        return new MockResponse('', ['http_code' => 429, 'response_headers' => ['RateLimit-Reset' => (string) $reset]]);
    }
}
