<?php

declare(strict_types=1);

namespace App\Contributions\Command;

use App\Contributions\ValueObject\FileKind;
use App\Contributions\ValueObject\IncomingFile;

/**
 * The invited person uploaded files: all of them are stored or none. A new author photo replaces the old one. Not
 * audited, as `SaveStep`.
 */
final readonly class StoreFiles
{
    /**
     * @param list<IncomingFile> $files
     */
    public function __construct(
        public string $invitationId,
        public FileKind $kind,
        public array $files,
    ) {
    }
}
