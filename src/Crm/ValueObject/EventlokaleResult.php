<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * What the listings export decides for one crawled venue (`app:crm:export-eventlokale-venues`), as the
 * report's `result` column writes it.
 */
enum EventlokaleResult: string
{
    /** A folder is written. */
    case Export = 'export';
    /** The site already has this venue. */
    case Listed = 'listed';
    /** The venue said no in the owner's customer sheet. */
    case Refused = 'refused';
    /** It may be a venue the site has; left out until a person releases the row. */
    case Doubtful = 'doubtful';
    /** The crawl's data gives no valid listing. */
    case Unusable = 'unusable';
}
