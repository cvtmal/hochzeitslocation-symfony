<?php

declare(strict_types=1);

namespace App\Contributions\Command;

/**
 * The next piece of an announced video (#105); the handler returns an `UploadProgress`. Not audited, as `SaveStep`.
 */
final readonly class AppendPiece
{
    /**
     * @param string $fileId   as the request sent it
     * @param int    $offset   where the piece starts in the whole file
     * @param string $path     where the piece lies now
     * @param string $mimeType detected from the piece; read only at offset 0
     */
    public function __construct(
        public string $invitationId,
        public string $fileId,
        public int $offset,
        public string $path,
        public string $mimeType,
    ) {
    }
}
