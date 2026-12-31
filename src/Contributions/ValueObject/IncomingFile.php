<?php

declare(strict_types=1);

namespace App\Contributions\ValueObject;

/**
 * An uploaded file that passed the form's rules and is not stored yet.
 */
final readonly class IncomingFile
{
    /**
     * @param string $path         where the upload lies now
     * @param string $originalName the client's name, valid UTF-8 without a NUL
     * @param string $mimeType     detected from the content, a key of `FileStore::EXTENSIONS`
     * @param int    $size         in bytes
     */
    public function __construct(
        public string $path,
        public string $originalName,
        public string $mimeType,
        public int $size,
    ) {
    }
}
