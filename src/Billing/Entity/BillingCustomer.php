<?php

declare(strict_types=1);

namespace App\Billing\Entity;

use App\Billing\Repository\BillingCustomerRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Which customer of the billing system a Location is. The id of the Location is the CRM's, without a foreign key.
 */
#[ORM\Entity(repositoryClass: BillingCustomerRepository::class)]
#[ORM\Table(name: 'billing_customers')]
class BillingCustomer
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $companyId;

    #[ORM\Column(type: Types::STRING, length: 64)]
    private string $reference;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(string $companyId, string $reference, \DateTimeImmutable $now)
    {
        $this->companyId = $companyId;
        $this->reference = $reference;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function link(string $reference, \DateTimeImmutable $now): void
    {
        if ($reference !== $this->reference) {
            $this->reference = $reference;
            $this->updatedAt = $now;
        }
    }

    public function companyId(): string
    {
        return $this->companyId;
    }

    public function reference(): string
    {
        return $this->reference;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
