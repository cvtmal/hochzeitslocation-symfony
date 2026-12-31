<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Contributions\ValueObject\FileKind;

/**
 * One uploaded file, for the person and for staff.
 */
final readonly class FileDetail
{
    /** Only Safari shows these, so every browser gets them as a download. */
    private const array DOWNLOAD_ONLY = ['image/heic', 'image/heif'];

    public function __construct(
        public string $id,
        public string $invitationId,
        public FileKind $kind,
        public string $originalName,
        public string $storedName,
        public int $size,
        public string $mimeType,
        public \DateTimeImmutable $createdAt,
        public bool $hasPreview,
    ) {
    }

    public function opensInBrowser(): bool
    {
        return !\in_array($this->mimeType, self::DOWNLOAD_ONLY, true);
    }
}
