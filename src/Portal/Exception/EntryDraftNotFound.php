<?php

declare(strict_types=1);

namespace App\Portal\Exception;

use App\Shared\Exception\DomainException;

/**
 * The manager has no such entry draft: it never was theirs, or it has become a location since the page was opened.
 */
final class EntryDraftNotFound extends DomainException
{
    private function __construct(public readonly string $draftId)
    {
        parent::__construct(\sprintf('There is no entry draft "%s".', $draftId));
    }

    public static function forId(string $draftId): self
    {
        return new self($draftId);
    }
}
