<?php

declare(strict_types=1);

namespace App\Contributions\Exception;

use App\Shared\Exception\DomainException;

/**
 * An upload would go above what one invitation may hold (R-98), or a video has a type that is not accepted (#105).
 * Nothing of it was stored.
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

    public static function tooManyVideos(): self
    {
        return new self('The invitation would hold too many videos.', 'contributions.file.limit_videos');
    }

    public static function videoTooLarge(): self
    {
        return new self('The video is too large.', 'contributions.file.video_too_large');
    }

    public static function videoType(): self
    {
        return new self('The video is neither MP4, MOV nor WebM.', 'contributions.file.video_type');
    }
}
