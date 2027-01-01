<?php

declare(strict_types=1);

namespace App\Billing\Entity;

use App\Billing\Repository\BillingSettingsRepository;
use App\Billing\ValueObject\AccountIds;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The access token, in clear text (S34), and the ids of the account. The table holds one row, for SYSTEM.
 */
#[ORM\Entity(repositoryClass: BillingSettingsRepository::class)]
#[ORM\Table(name: 'billing_settings')]
class BillingSettings
{
    public const string SYSTEM = 'bexio';

    #[ORM\Id]
    #[ORM\Column(type: Types::STRING, length: 20)]
    private string $system;

    #[ORM\Column(type: Types::STRING, length: 4096, nullable: true)]
    private ?string $apiToken = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $apiTokenStoredAt = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $userId = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $languageId = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $bankAccountId = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $currencyId = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $paymentTypeId = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $accountId = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $taxId = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->system = self::SYSTEM;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function change(#[\SensitiveParameter] ?string $apiToken, AccountIds $ids): void
    {
        $this->updatedAt = new \DateTimeImmutable();

        if ($apiToken !== $this->apiToken) {
            $this->apiToken = $apiToken;
            $this->apiTokenStoredAt = null === $apiToken ? null : $this->updatedAt;
        }

        $this->userId = $ids->userId;
        $this->languageId = $ids->languageId;
        $this->bankAccountId = $ids->bankAccountId;
        $this->currencyId = $ids->currencyId;
        $this->paymentTypeId = $ids->paymentTypeId;
        $this->accountId = $ids->accountId;
        $this->taxId = $ids->taxId;
    }

    public function system(): string
    {
        return $this->system;
    }

    public function apiTokenStoredAt(): ?\DateTimeImmutable
    {
        return $this->apiTokenStoredAt;
    }

    public function ids(): AccountIds
    {
        return new AccountIds(
            $this->userId,
            $this->languageId,
            $this->bankAccountId,
            $this->currencyId,
            $this->paymentTypeId,
            $this->accountId,
            $this->taxId,
        );
    }
}
