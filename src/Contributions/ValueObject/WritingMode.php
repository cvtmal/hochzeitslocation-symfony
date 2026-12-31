<?php

declare(strict_types=1);

namespace App\Contributions\ValueObject;

/**
 * How a Hochzeitstipp is written: one answer per question of the topic, or one text of its own (#103).
 */
enum WritingMode: string
{
    case Questions = 'questions';
    case Free = 'free';
}
