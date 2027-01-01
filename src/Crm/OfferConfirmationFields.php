<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\ValueObject\ConfirmationField;
use App\Crm\ValueObject\OfferConfirmationField;

/**
 * The fields of an offer's confirmation, in their order. Whoever shows, reads or writes the answers walks this service
 * and never `OfferConfirmationField::cases()`, so that a test can pass other fields.
 */
final readonly class OfferConfirmationFields
{
    /**
     * @param list<ConfirmationField>|null $fields
     */
    public function __construct(
        private ?array $fields = null,
    ) {
    }

    /**
     * @return list<ConfirmationField>
     */
    public function all(): array
    {
        return $this->fields ?? OfferConfirmationField::cases();
    }
}
