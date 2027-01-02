<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

enum PackageWishOutcome
{
    case NothingToSend;
    case Sent;
    case RateLimited;
    /** The entry is in review: what was ordered stands until staff decide. */
    case InReview;
}
