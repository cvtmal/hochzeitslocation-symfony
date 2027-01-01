<?php

declare(strict_types=1);

namespace App\Billing\Adapter\Bexio;

use App\Billing\Exception\BillingNotConfigured;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The ids are strings because `%env(int:…)%` throws on an empty value, and empty is a valid state.
 */
final readonly class BexioConfig
{
    public function __construct(
        #[\SensitiveParameter]
        #[Autowire(env: 'BEXIO_API_TOKEN')]
        public string $token,
        #[Autowire(env: 'BEXIO_USER_ID')]
        private string $userId,
        #[Autowire(env: 'BEXIO_LANGUAGE_ID')]
        private string $languageId,
        #[Autowire(env: 'BEXIO_BANK_ACCOUNT_ID')]
        private string $bankAccountId,
        #[Autowire(env: 'BEXIO_CURRENCY_ID')]
        private string $currencyId,
        #[Autowire(env: 'BEXIO_PAYMENT_TYPE_ID')]
        private string $paymentTypeId,
        #[Autowire(env: 'BEXIO_ACCOUNT_ID')]
        private string $accountId,
        #[Autowire(env: 'BEXIO_TAX_ID')]
        private string $taxId,
    ) {
    }

    /**
     * @return array<string, string> value by variable, without the token
     */
    public function settings(): array
    {
        return [
            'BEXIO_USER_ID' => $this->userId,
            'BEXIO_LANGUAGE_ID' => $this->languageId,
            'BEXIO_BANK_ACCOUNT_ID' => $this->bankAccountId,
            'BEXIO_CURRENCY_ID' => $this->currencyId,
            'BEXIO_PAYMENT_TYPE_ID' => $this->paymentTypeId,
            'BEXIO_ACCOUNT_ID' => $this->accountId,
            'BEXIO_TAX_ID' => $this->taxId,
        ];
    }

    /**
     * @return array<string, int> id by variable
     */
    public function ids(string ...$variables): array
    {
        $settings = $this->settings();
        $missing = '' === $this->token ? ['BEXIO_API_TOKEN'] : [];
        $ids = [];

        foreach ($variables as $variable) {
            if (ctype_digit($settings[$variable])) {
                $ids[$variable] = (int) $settings[$variable];
            } else {
                $missing[] = $variable;
            }
        }

        if ([] !== $missing) {
            throw BillingNotConfigured::missing(...$missing);
        }

        return $ids;
    }
}
