<?php

declare(strict_types=1);

namespace App\Factory;

use App\Billing\Entity\BillingCustomer;
use App\Shared\Uid\EntityId;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * The reference is no number, so the Bexio adapter refuses it without a request.
 *
 * @extends PersistentObjectFactory<BillingCustomer>
 */
final class BillingCustomerFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return BillingCustomer::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'companyId' => EntityId::generate(),
            'reference' => 'demo-kunde-'.self::faker()->unique()->numberBetween(1, 99999),
            'now' => new \DateTimeImmutable(),
        ];
    }
}
