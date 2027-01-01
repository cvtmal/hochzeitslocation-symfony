<?php

declare(strict_types=1);

namespace App\Tests\Integration\Billing;

use App\Billing\Adapter\Bexio\BexioBillingSystem;
use App\Billing\Adapter\InMemory\InMemoryBillingSystem;
use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Port\BillingSystem;
use App\Tests\Support\Billing\FakeBexio;
use App\Tests\Support\Http\WixImageResponses;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\Response\MockResponse;

final class BillingWiringTest extends KernelTestCase
{
    public function test_tests_get_the_in_memory_system(): void
    {
        self::assertInstanceOf(InMemoryBillingSystem::class, self::getContainer()->get(BillingSystem::class));
    }

    public function test_bexio_without_a_token_says_what_is_missing(): void
    {
        $this->expectException(BillingNotConfigured::class);
        $this->expectExceptionMessage('BEXIO_API_TOKEN');

        self::service(BexioBillingSystem::class)->invoice('871');
    }

    public function test_bexio_reads_an_invoice_through_its_client(): void
    {
        $saved = [$_SERVER['BEXIO_API_TOKEN'] ?? null, $_ENV['BEXIO_API_TOKEN'] ?? null];
        $_SERVER['BEXIO_API_TOKEN'] = $_ENV['BEXIO_API_TOKEN'] = 'test-token';
        try {
            $response = new MockResponse('{"id": 871, "document_nr": "RE-00871", "total": "529.70", "total_remaining_payments": "529.70", "is_valid_from": "2027-01-04", "is_valid_to": "2027-02-03", "kb_item_status_id": 8}');
            self::service(WixImageResponses::class)->url('https://api.bexio.com/2.0/kb_invoice/871', $response);

            $invoice = self::service(BexioBillingSystem::class)->invoice('871');

            self::assertSame('RE-00871', $invoice->number);
            self::assertContains('Accept: application/json', $response->getRequestOptions()['headers']);
            self::assertContains('Authorization: Bearer test-token', $response->getRequestOptions()['headers']);
        } finally {
            [$_SERVER['BEXIO_API_TOKEN'], $_ENV['BEXIO_API_TOKEN']] = $saved;
        }
    }

    public function test_the_check_command_reaches_bexio_once_the_adapter_is_in_place(): void
    {
        FakeBexio::connect(self::getContainer());
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $check = new CommandTester((new Application($kernel))->find('app:billing:check'));

        self::assertSame(1, $check->execute([]));
        self::assertStringContainsString('BEXIO_API_TOKEN', $check->getDisplay());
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
