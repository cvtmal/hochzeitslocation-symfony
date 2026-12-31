<?php

declare(strict_types=1);

namespace App\Contributions\Questionnaire;

/**
 * How a field is asked, and with it the stored value: string for text, email and textarea, bool for a checkbox, the
 * enum value for the profession, a list of non-empty strings for links, `{"text", "venue"}` for the venue.
 */
enum FieldType: string
{
    case Text = 'text';
    case Email = 'email';
    case Textarea = 'textarea';
    case Profession = 'profession';
    case Venue = 'venue';
    case Links = 'links';
    case Checkbox = 'checkbox';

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
            self::Profession, self::Checkbox => null,
        };
    }
}
