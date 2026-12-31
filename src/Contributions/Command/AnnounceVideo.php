<?php

declare(strict_types=1);

namespace App\Contributions\Command;

/**
 * The invited person starts or continues the upload of a video (#105); the handler returns an `UploadProgress`. Not
 * audited, as `SaveStep`.
 */
final readonly class AnnounceVideo
{
    /**
     * @param string $name the file's name on the person's device, valid UTF-8
     * @param int    $size of the whole file in bytes
     */
    public function __construct(
        public string $invitationId,
        public string $name,
        public int $size,
    ) {
    }
}
