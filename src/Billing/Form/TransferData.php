<?php

declare(strict_types=1);

namespace App\Billing\Form;

use App\Billing\Command\PrepareCustomer;
use Symfony\Component\Validator\Constraints as Assert;

final class TransferData
{
    /** The choice «Neuen Kunden anlegen»; every other value is a customer's reference. */
    public const string NEW_CUSTOMER = 'neu';

    /** Null when the page offers no choice: the linked customer stays. */
    #[Assert\NotBlank(message: 'billing.transfer.customer', groups: ['choice'])]
    public ?string $customer = null;

    /** The linked customer that the page showed, not the one of now: see {@see PrepareCustomer::$linkedReference}. */
    public ?string $linked = null;

    public function toCommand(string $invoiceId): PrepareCustomer
    {
        $createNew = self::NEW_CUSTOMER === $this->customer;

        return new PrepareCustomer($invoiceId, $createNew ? null : $this->customer, $createNew, $this->linked);
    }
}
