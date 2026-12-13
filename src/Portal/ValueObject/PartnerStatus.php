<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

/**
 * Where the review of a partner submission stands (#84). Only an approved partner is shown on /partner.
 */
enum PartnerStatus: string
{
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
