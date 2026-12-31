<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

enum PackageWishOutcome
{
    case NothingToSend;
    case Sent;
    case RateLimited;
    case NotSent;
}
