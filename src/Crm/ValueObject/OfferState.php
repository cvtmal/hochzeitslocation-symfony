<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * How a sent offer stands. The first that is true counts: a confirmed offer stays confirmed past its date.
 */
enum OfferState: string
{
    case Confirmed = 'confirmed';
    case Replaced = 'replaced';
    case Expired = 'expired';
    case Open = 'open';

    public static function of(bool $confirmed, bool $replaced, bool $expired): self
    {
        return match (true) {
            $confirmed => self::Confirmed,
            $replaced => self::Replaced,
            $expired => self::Expired,
            default => self::Open,
        };
    }

    public function labelKey(): string
    {
        return 'offer.state.'.$this->value;
    }

    /**
     * The tone of `admin/components/_pill.html.twig`.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Confirmed => 'green',
            self::Open => 'blue',
            self::Expired => 'amber',
            self::Replaced => 'grey',
        };
    }
}
