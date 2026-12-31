<?php

declare(strict_types=1);

namespace App\Contributions\ValueObject;

/**
 * How far the invited person has come (R-90). It only moves forward; locked and expired are no states.
 */
enum InvitationState: string
{
    case Open = 'open';
    case Opened = 'opened';
    case Started = 'started';
    case Submitted = 'submitted';
}
