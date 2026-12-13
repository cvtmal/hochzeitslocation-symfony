<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

/**
 * What the nightly link check found on a partner's website (#84): a link to this site, or none.
 */
enum PartnerLinkState: string
{
    case Found = 'found';
    case NotFound = 'not_found';
}
