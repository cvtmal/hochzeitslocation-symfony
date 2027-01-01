<?php

declare(strict_types=1);

namespace App\Tests\Unit\Billing;

use App\Billing\Port\BillingSystem;
use App\Tests\Support\Billing\FakeBexio;
use Symfony\Component\HttpClient\MockHttpClient;

final class BexioBehaviourTest extends BillingSystemTestCase
{
    protected function billing(): BillingSystem
    {
        return FakeBexio::adapter(new MockHttpClient(new FakeBexio(), FakeBexio::URL));
    }
}
