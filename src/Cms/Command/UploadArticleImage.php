<?php

declare(strict_types=1);

namespace App\Cms\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;
use App\Shared\Uid\EntityId;

/**
 * Stores one image for the text of articles (#24.6) and answers its basename. The basename is
 * drawn here, not in the handler, because the audit row names the image by it.
 */
final readonly class UploadArticleImage implements AuditableCommand
{
    private function __construct(
        public string $basename,
        public string $path,
        public string $mimeType,
    ) {
    }

    /**
     * @param string $path     the uploaded file, already moved out of PHP's reach
     * @param string $mimeType the type the upload was checked as: image/jpeg, image/png or image/webp
     */
    public static function fromFile(string $path, string $mimeType): self
    {
        return new self(EntityId::generate(), $path, $mimeType);
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('article_image', $this->basename);
    }

    public function auditSummary(): array
    {
        return ['type' => $this->mimeType];
    }
}
