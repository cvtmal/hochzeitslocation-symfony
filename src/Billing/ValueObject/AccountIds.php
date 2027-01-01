<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

/**
 * The ids of the account in the billing system, null while one is not chosen. The one place that maps the name of
 * a setting to its property.
 */
final readonly class AccountIds
{
    public function __construct(
        public ?int $userId = null,
        public ?int $languageId = null,
        public ?int $bankAccountId = null,
        public ?int $currencyId = null,
        public ?int $paymentTypeId = null,
        public ?int $accountId = null,
        public ?int $taxId = null,
    ) {
    }

    /**
     * @param array<string, ?int> $ids by setting name; a missing one is null
     */
    public static function fromArray(array $ids): self
    {
        return new self(
            $ids['user_id'] ?? null,
            $ids['language_id'] ?? null,
            $ids['bank_account_id'] ?? null,
            $ids['currency_id'] ?? null,
            $ids['payment_type_id'] ?? null,
            $ids['account_id'] ?? null,
            $ids['tax_id'] ?? null,
        );
    }

    /**
     * @return array<string, ?int> by setting name
     */
    public function toArray(): array
    {
        return [
            'user_id' => $this->userId,
            'language_id' => $this->languageId,
            'bank_account_id' => $this->bankAccountId,
            'currency_id' => $this->currencyId,
            'payment_type_id' => $this->paymentTypeId,
            'account_id' => $this->accountId,
            'tax_id' => $this->taxId,
        ];
    }
}
