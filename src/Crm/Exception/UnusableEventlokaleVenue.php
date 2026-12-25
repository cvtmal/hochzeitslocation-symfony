<?php

declare(strict_types=1);

namespace App\Crm\Exception;

use App\Shared\Exception\DomainException;

/**
 * A crawled venue gives no valid listing. The message is the report's reason: it names the rule, never a
 * value of the crawl.
 */
final class UnusableEventlokaleVenue extends DomainException
{
    public static function noName(): self
    {
        return new self('no name, or one longer than 150 characters');
    }

    public static function noCapacity(): self
    {
        return new self('maximum capacity is 0 or above 50000');
    }

    public static function skippedKind(): self
    {
        return new self('a mobile or digital location');
    }

    public static function noZip(): self
    {
        return new self('no four-digit ZIP');
    }

    public static function unknownZip(): self
    {
        return new self('ZIP not in the towns list');
    }

    public static function ambiguousTown(): self
    {
        return new self('ZIP known, town name ambiguous');
    }

    public static function noEmail(): self
    {
        return new self('no valid inquiry e-mail');
    }

    public static function noDetail(): self
    {
        return new self('no detail payload in the crawl cache');
    }
}
