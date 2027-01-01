<?php

declare(strict_types=1);

namespace App\Billing\Entity;

use App\Billing\Repository\BillingSettingsRepository;
use App\Billing\ValueObject\AccountIds;
use App\Billing\ValueObject\ConnectionTokens;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * How we get into the billing system, in clear text (S34), and the ids of the account. The table holds one row, for
 * SYSTEM. A stored connection is used before `api_token`. Its tokens are also renewed outside the entity manager
 * (the adapter's renewal), so nothing here may write them except connect() and disconnect().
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

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $oauthClientId = null;

    #[ORM\Column(type: Types::STRING, length: 4096, nullable: true)]
    private ?string $oauthClientSecret = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $oauthAccessToken = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $oauthAccessTokenExpiresAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $oauthRefreshToken = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $oauthConnectedAt = null;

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

    /**
     * Another client id ends the connection: its tokens belong to the old one.
     */
    public function change(
        #[\SensitiveParameter] ?string $apiToken,
        ?string $clientId,
        #[\SensitiveParameter] ?string $clientSecret,
        AccountIds $ids,
    ): void {
        $this->updatedAt = new \DateTimeImmutable();

        if ($apiToken !== $this->apiToken) {
            $this->apiToken = $apiToken;
            $this->apiTokenStoredAt = null === $apiToken ? null : $this->updatedAt;
        }

        if ($clientId !== $this->oauthClientId) {
            $this->disconnect();
        }
        $this->oauthClientId = $clientId;
        $this->oauthClientSecret = $clientSecret;

        $this->userId = $ids->userId;
        $this->languageId = $ids->languageId;
        $this->bankAccountId = $ids->bankAccountId;
        $this->currencyId = $ids->currencyId;
        $this->paymentTypeId = $ids->paymentTypeId;
        $this->accountId = $ids->accountId;
        $this->taxId = $ids->taxId;
    }

    public function hasClient(): bool
    {
        return null !== $this->oauthClientId && null !== $this->oauthClientSecret;
    }

    public function connect(#[\SensitiveParameter] ConnectionTokens $tokens, \DateTimeImmutable $now): void
    {
        $this->oauthAccessToken = $tokens->accessToken;
        $this->oauthAccessTokenExpiresAt = $tokens->expiresAt;
        $this->oauthRefreshToken = $tokens->refreshToken;
        $this->oauthConnectedAt = $now;
        $this->updatedAt = $now;
    }

    public function disconnect(): void
    {
        $this->oauthAccessToken = null;
        $this->oauthAccessTokenExpiresAt = null;
        $this->oauthRefreshToken = null;
        $this->oauthConnectedAt = null;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function connection(): ?ConnectionTokens
    {
        return null === $this->oauthAccessToken || null === $this->oauthAccessTokenExpiresAt || null === $this->oauthRefreshToken
            ? null
            : new ConnectionTokens($this->oauthAccessToken, $this->oauthAccessTokenExpiresAt, $this->oauthRefreshToken);
    }

    public function connectedAt(): ?\DateTimeImmutable
    {
        return $this->oauthConnectedAt;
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
