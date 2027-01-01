<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * One optional answer on the confirmation page of an offer. `OfferConfirmationField` is the only implementation in
 * production; the interface is there because a test adds a field of its own, and an enum gets no case at run time.
 */
interface ConfirmationField
{
    /**
     * The key in the stored JSON.
     */
    public function key(): string;

    /**
     * @return 'text'|'email'|'textarea'
     */
    public function inputType(): string;

    /**
     * @return positive-int
     */
    public function maxLength(): int;

    /**
     * In the `crm` catalogue.
     */
    public function labelKey(): string;
}
