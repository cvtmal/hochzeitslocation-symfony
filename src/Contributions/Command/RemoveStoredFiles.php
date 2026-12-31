<?php

declare(strict_types=1);

namespace App\Contributions\Command;

/**
 * Delete bytes whose row is gone or marked deleted. Dispatched with DispatchAfterCurrentBusStamp, so it runs only after the
 * transaction committed.
 */
final readonly class RemoveStoredFiles
{
    /**
     * @param string|null $storedName one file with its preview, or null for everything of the invitation
     */
    public function __construct(
        public string $invitationId,
        public ?string $storedName = null,
    ) {
    }
}
