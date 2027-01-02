<?php

declare(strict_types=1);

namespace App\Crm\Command;

/**
 * Writes the invoice of a won sign-up as a draft (#131); a person transfers and sends it. Not auditable: the
 * `SaveInvoice` inside is.
 */
final readonly class DraftSignupInvoice
{
    public function __construct(
        public string $dealId,
    ) {
    }
}
