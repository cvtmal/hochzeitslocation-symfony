<?php

declare(strict_types=1);

namespace App\Tests\Unit\Billing;

use App\Billing\Console\CheckBillingCommand;
use App\Tests\Support\Billing\FakeBexio;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CheckBillingCommandTest extends TestCase
{
    public function test_without_a_token_it_names_the_variable_and_sends_nothing(): void
    {
        $http = new MockHttpClient([], FakeBexio::URL);
        $tester = new CommandTester(new CheckBillingCommand(FakeBexio::adapter($http, '')));

        self::assertSame(1, $tester->execute([]));
        self::assertStringContainsString('BEXIO_API_TOKEN', $tester->getDisplay());
        self::assertSame(0, $http->getRequestsCount());
    }

    public function test_with_every_id_right_it_succeeds_and_lists_the_choices(): void
    {
        $tester = new CommandTester(new CheckBillingCommand(FakeBexio::adapter(new MockHttpClient(new FakeBexio(), FakeBexio::URL))));

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('Connected to Firma Test GmbH as Eva Beispiel.', $tester->getDisplay());
        self::assertStringContainsString('BEXIO_ACCOUNT_ID = 101', $tester->getDisplay());
        self::assertStringContainsString('101  3400 Dienstleistungserlöse', $tester->getDisplay());
    }

    public function test_an_empty_id_and_one_that_is_not_a_choice_fail(): void
    {
        $billing = FakeBexio::adapter(new MockHttpClient(new FakeBexio(), FakeBexio::URL), ids: ['currencyId' => '', 'taxId' => '99']);
        $tester = new CommandTester(new CheckBillingCommand($billing));

        self::assertSame(1, $tester->execute([]));
        self::assertStringContainsString('BEXIO_CURRENCY_ID = (empty)', $tester->getDisplay());
        self::assertStringContainsString('from their list: BEXIO_CURRENCY_ID, BEXIO_TAX_ID', $tester->getDisplay());
    }

    public function test_an_unavailable_system_gives_a_message(): void
    {
        $http = new MockHttpClient([new MockResponse('', ['http_code' => 503])], FakeBexio::URL);
        $tester = new CommandTester(new CheckBillingCommand(FakeBexio::adapter($http)));

        self::assertSame(1, $tester->execute([]));
        self::assertStringContainsString('The billing system is not available: HTTP 503', $tester->getDisplay());
        self::assertStringNotContainsString('.php', $tester->getDisplay());
    }
}
