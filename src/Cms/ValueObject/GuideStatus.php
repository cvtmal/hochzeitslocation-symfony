<?php

declare(strict_types=1);

namespace App\Cms\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Where a guide (#80) or an Erfahrungsbericht (#22) stands on the back office's list: a draft has
 * no publication date, a scheduled one a date after today (Zurich), a live one a date up to today.
 */
enum GuideStatus: string implements TranslatableInterface
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Live = 'live';

    /**
     * The pill's tone in `admin/components/_pill`.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'grey',
            self::Scheduled => 'amber',
            self::Live => 'green',
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('guides.status.'.$this->value, [], 'cms', $locale);
    }
}
