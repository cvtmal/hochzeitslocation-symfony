<?php

declare(strict_types=1);

namespace App\Venues\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Sets the one photo of the hosts (#96, S27), in place of the stored one if there is one. `sourceFile` is the
 * uploaded file's temporary path, `extension` comes from its detected type (AddVenuePhoto::EXTENSIONS). The original
 * is stored at `cms/<number>/hosts/<sha256>.<extension>` under MEDIA_ROOT; the stored file again writes nothing.
 */
final readonly class ReplaceVenueHostsPhoto implements AuditableCommand
{
    public function __construct(
        public int $venueNumber,
        public string $sourceFile,
        public string $extension,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('venue', (string) $this->venueNumber);
    }

    public function auditSummary(): array
    {
        return ['type' => $this->extension];
    }
}
