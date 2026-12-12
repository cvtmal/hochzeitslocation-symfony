<?php

declare(strict_types=1);

namespace App\Cms\ValueObject;

/**
 * A landing page as the back office names it (#26, P11): the key prefix of its content_blocks
 * rows (`canton.zh`, `town.<uuid>`, `kind.winery`), and the limits of its three
 * texts. Rows under the prefixes of the old Gebäude-Art pages of before #59 stay in the table unread: no
 * route and no command accepts them, and no reader looks them up (#66 removes them). The limits are #16's: a title of at most 60 and a description of at most 155 code
 * points, counted on the trimmed text, as the editor's counter does.
 */
final readonly class LandingKey
{
    public const string REQUIREMENT = '(?:canton|town|kind)\.[a-z0-9_-]+';

    public const int INTRO_MAX_LENGTH = 600;
    public const int TITLE_MAX_LENGTH = 60;
    public const int DESCRIPTION_MAX_LENGTH = 155;

    /** @var array<string, int> field → code points */
    public const array MAX_LENGTHS = [
        'intro' => self::INTRO_MAX_LENGTH,
        'title' => self::TITLE_MAX_LENGTH,
        'description' => self::DESCRIPTION_MAX_LENGTH,
    ];

    public static function isValid(string $keyPrefix): bool
    {
        return 1 === preg_match('/\A'.self::REQUIREMENT.'\z/', $keyPrefix);
    }

    /**
     * @throws \InvalidArgumentException for a field other than intro, title or description
     */
    public static function maxLength(string $field): int
    {
        return self::MAX_LENGTHS[$field] ?? throw new \InvalidArgumentException(\sprintf('"%s" is not a landing page text.', $field));
    }
}
