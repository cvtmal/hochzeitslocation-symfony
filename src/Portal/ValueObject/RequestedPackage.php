<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * The packages a location can ask for on the price page. The free one needs no request, so it is no case here.
 */
enum RequestedPackage: string
{
    case Standard = 'standard';
    case Premium = 'premium';

    public function label(): TranslatableMessage
    {
        return new TranslatableMessage('offer.package.'.$this->value.'.name', [], 'portal');
    }
}
