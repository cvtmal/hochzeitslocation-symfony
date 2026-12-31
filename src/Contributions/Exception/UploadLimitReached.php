<?php

declare(strict_types=1);

namespace App\Contributions\Exception;

use App\Shared\Exception\DomainException;

/**
 * An upload would go above what one invitation may hold (R-98). Nothing of it was stored.
 */
final class UploadLimitReached extends DomainException
{
    /**
     * @param string $messageKey the sentence for the person, in the domain `validators`
     */
    private function __construct(string $message, public readonly string $messageKey)
    {
        parent::__construct($message);
    }

    public static function tooManyPhotos(): self
    {
        return new self('The invitation would hold too many photos.', 'contributions.file.limit_photos');
    }

    public static function tooLarge(): self
    {
        return new self('The files of the invitation would be too large in all.', 'contributions.file.limit_total');
    }
}
