<?php

declare(strict_types=1);

namespace App\Contributions\Command;

/**
 * The invited person removes one of their files. Not audited, as `SaveStep`.
 */
final readonly class RemoveFile
{
    /**
     * @param string $fileId as the request sent it; anything unknown is ignored
     */
    public function __construct(
        public string $invitationId,
        public string $fileId,
    ) {
    }
}
