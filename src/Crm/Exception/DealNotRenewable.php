<?php

declare(strict_types=1);

namespace App\Crm\Exception;

use App\Shared\Exception\DomainException;

/**
 * The notice and the cancellation (S41) are for a won deal whose end is inside `RenewalWindow`, that no later deal
 * replaced and whose package its Eintrag carries; a cancelled term gets no notice.
 */
final class DealNotRenewable extends DomainException
{
    private function __construct(string $message)
    {
        parent::__construct($message);
    }

    public static function noRunningContract(string $dealId): self
    {
        return new self(\sprintf('Deal "%s" has no won contract to renew.', $dealId));
    }

    public static function outsideWindow(string $dealId): self
    {
        return new self(\sprintf('The contract of deal "%s" does not end inside the renewal window.', $dealId));
    }

    public static function alreadyRenewed(string $dealId): self
    {
        return new self(\sprintf('Deal "%s" was renewed already.', $dealId));
    }

    public static function notCarried(string $dealId): self
    {
        return new self(\sprintf('The Eintrag of deal "%s" does not carry its package.', $dealId));
    }

    public static function cancelled(string $dealId): self
    {
        return new self(\sprintf('Deal "%s" is cancelled for the end of its term.', $dealId));
    }
}
