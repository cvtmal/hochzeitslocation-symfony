<?php

declare(strict_types=1);

namespace App\Contributions\ValueObject;

/**
 * How far the guide on a topic has come (R-103), in this order.
 */
enum TopicState: string
{
    case Open = 'open';
    case Requested = 'requested';
    case InProgress = 'in_progress';
    case Submitted = 'submitted';
    case Published = 'published';

    public function isAfter(self $other): bool
    {
        return array_search($this, self::cases(), true) > array_search($other, self::cases(), true);
    }
}
