<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * What a deal still needs before an offer can go out (S38). The panel names each.
 */
enum OfferGap: string
{
    case Package = 'package';
    case Price = 'price';
    case Contact = 'contact';

    public function labelKey(): string
    {
        return 'offer.gap.'.$this->value;
    }
}
