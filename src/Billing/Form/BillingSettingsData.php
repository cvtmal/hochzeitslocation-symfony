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

    /** @var array<string, ?int> by setting name */
    public array $ids = [];

    public static function fromRow(BillingSettingsRow $row): self
    {
        $data = new self();
        $data->apiToken = $row->apiToken;
        $data->ids = $row->ids->toArray();

        return $data;
    }

    /**
     * @return list<string> names of the settings that differ from the stored row
     */
    public function changedFields(BillingSettingsRow $stored): array
    {
        $changed = $this->token() === $stored->apiToken ? [] : ['api_token'];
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
        return new SaveBillingSettings($this->token(), AccountIds::fromArray($this->ids), $changed);
    }

    private function token(): ?string
    {
        return '' === $this->apiToken ? null : $this->apiToken;
    }
}
