<?php

declare(strict_types=1);

namespace App\Contributions\Questionnaire;

use App\Contributions\ValueObject\FileKind;

/**
 * How a field is asked, and with it the stored value: string for text, email and textarea, bool for a checkbox, the
 * enum value for the profession and the way of writing, a list of non-empty strings for links, `{"text", "venue"}` for the venue. Uploaded
 * files are no answers: they lie in `contribution_files`.
 */
enum FieldType: string
{
    case Text = 'text';
    case Email = 'email';
    case Textarea = 'textarea';
    case Profession = 'profession';
    case WritingMode = 'writing_mode';
    case Venue = 'venue';
    case Links = 'links';
    case Checkbox = 'checkbox';
    case Photos = 'photos';
    case AuthorPhoto = 'author_photo';

    /**
     * In characters, for links per link; null where nothing is typed.
     *
     * @return positive-int|null
     */
    public function maxLength(): ?int
    {
        return match ($this) {
            self::Text, self::Venue => 200,
            self::Email => 180,
            self::Textarea => 10_000,
            self::Links => 500,
            self::Profession, self::WritingMode, self::Checkbox, self::Photos, self::AuthorPhoto => null,
        };
    }

    /**
     * What the files of the field are stored as; null for a field with an answer.
     */
    public function fileKind(): ?FileKind
    {
        return match ($this) {
            self::Photos => FileKind::Photo,
            self::AuthorPhoto => FileKind::AuthorPhoto,
            default => null,
        };
    }
}
