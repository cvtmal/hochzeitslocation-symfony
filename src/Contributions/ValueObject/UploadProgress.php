<?php

declare(strict_types=1);

namespace App\Contributions\ValueObject;

/**
 * Where the upload of a video stands (#105): the next piece starts at `$received`.
 */
final readonly class UploadProgress
{
    public function __construct(
        public string $id,
        public int $received,
    ) {
    }
}
