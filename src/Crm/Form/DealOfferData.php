<?php

declare(strict_types=1);

namespace App\Crm\Form;

/**
 * «Angebot senden» (S38). The rules are `PropertyConstraints`', set by `DealOfferType`. `expectedPackage` and
 * `expectedAmount` say what the text was filled with: the handler refuses the mail when the deal has moved on (D5).
 */
final class DealOfferData
{
    public ?string $contact = null;
    public ?string $subject = null;
    public ?string $body = null;
    public ?string $expectedPackage = null;
    public ?string $expectedAmount = null;
}
