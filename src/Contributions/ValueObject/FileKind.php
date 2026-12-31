<?php

declare(strict_types=1);

namespace App\Contributions\ValueObject;

/**
 * What an uploaded file is (S30). Videos come with #105.
 */
enum FileKind: string
{
    case Photo = 'photo';
    case Video = 'video';
    case AuthorPhoto = 'author_photo';
}
