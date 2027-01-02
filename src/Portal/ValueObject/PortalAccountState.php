<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * How far a sign-up is (#131), in the order a manager passes the states. An account has one per Location and draft,
 * plus `Unconfirmed` as long as the address is not confirmed.
 */
enum PortalAccountState: string implements TranslatableInterface
{
    case Unconfirmed = 'unconfirmed';
    case NoEntry = 'no_entry';
    case Started = 'started';
    case Submitted = 'submitted';
    case Rejected = 'rejected';
    case Online = 'online';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('accounts.state.'.$this->value, [], 'portal', $locale);
    }
}
