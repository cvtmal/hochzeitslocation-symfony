<?php

declare(strict_types=1);

namespace App\Billing\Form;

use App\Billing\Command\SaveBillingSettings;
use App\Billing\ReadModel\BillingSettingsRow;
use App\Billing\ValueObject\AccountIds;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Refuses whatever a constraint of billing_settings would refuse: Postgres prints the refused row, token included.
 * The range of the ids is in BillingSettingsType.
 */
final class BillingSettingsData
{
    #[Assert\Length(max: 4096, maxMessage: 'billing.settings.token_too_long')]
    #[Assert\Regex('/\A[\x21-\x7E]+\z/', message: 'billing.settings.token')]
    public ?string $apiToken = null;

    #[Assert\Length(max: 255, maxMessage: 'billing.settings.client_too_long')]
    #[Assert\Regex('/\A[\x21-\x7E]+\z/', message: 'billing.settings.client')]
    public ?string $clientId = null;

    #[Assert\Length(max: 4096, maxMessage: 'billing.settings.client_too_long')]
    #[Assert\Regex('/\A[\x21-\x7E]+\z/', message: 'billing.settings.client')]
    public ?string $clientSecret = null;

    /** @var array<string, ?int> by setting name */
    public array $ids = [];

    public static function fromRow(BillingSettingsRow $row): self
    {
        $data = new self();
        $data->apiToken = $row->apiToken;
        $data->clientId = $row->clientId;
        $data->clientSecret = $row->clientSecret;
        $data->ids = $row->ids->toArray();

        return $data;
    }

    /**
     * @return list<string> names of the settings that differ from the stored row
     */
    public function changedFields(BillingSettingsRow $stored): array
    {
        $changed = array_keys(array_filter([
            'api_token' => self::filled($this->apiToken) !== $stored->apiToken,
            'client_id' => self::filled($this->clientId) !== $stored->clientId,
            'client_secret' => self::filled($this->clientSecret) !== $stored->clientSecret,
        ]));
        $ids = AccountIds::fromArray($this->ids)->toArray();

        foreach ($stored->ids->toArray() as $name => $id) {
            if ($ids[$name] !== $id) {
                $changed[] = $name;
            }
        }

        return $changed;
    }

    /**
     * @param list<string> $changed
     */
    public function toCommand(array $changed): SaveBillingSettings
    {
        return new SaveBillingSettings(
            self::filled($this->apiToken),
            AccountIds::fromArray($this->ids),
            $changed,
            self::filled($this->clientId),
            self::filled($this->clientSecret),
        );
    }

    private static function filled(#[\SensitiveParameter] ?string $value): ?string
    {
        return '' === $value ? null : $value;
    }
}
