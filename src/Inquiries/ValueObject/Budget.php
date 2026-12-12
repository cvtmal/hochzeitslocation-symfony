<?php

declare(strict_types=1);

namespace App\Inquiries\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The "Budget pro Gast" of an inquiry (#62, G6), stored in `inquiries.budget`
 * (chk_inquiries_budget); NULL when the guest chose nothing. The case order is the form's option
 * order and the CHECK's order.
 */
enum Budget: string implements TranslatableInterface
{
    case Under120 = 'under_120';
    case From120To200 = '120_200';
    case Over200 = 'over_200';
    case Open = 'open';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('budget.'.$this->value, [], 'inquiries', $locale);
    }
}
