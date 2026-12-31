<?php

declare(strict_types=1);

namespace App\Contributions\ValueObject;

/**
 * How long the videos of a sent questionnaire stay (#107): the one place for the purge, the reminder and the date staff
 * see. It counts calendar days in Zurich, because the nightly job runs before the hour at which most people send.
 */
final readonly class VideoRetention
{
    private const int DAYS = 90;
    private const int REMINDER_DAYS_BEFORE = 14;
    private const string ZONE = 'Europe/Zurich';

    /**
     * The day whose nightly job deletes the videos.
     */
    public static function deletionDay(\DateTimeImmutable $submittedAt): \DateTimeImmutable
    {
        return self::day($submittedAt, self::DAYS);
    }

    /**
     * The videos of a questionnaire sent before this are due for deletion.
     */
    public static function deletedIfSentBefore(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return self::day($now, 1 - self::DAYS);
    }

    /**
     * The videos of a questionnaire sent before this are due for the reminder.
     */
    public static function remindedIfSentBefore(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return self::day($now, 1 - self::DAYS + self::REMINDER_DAYS_BEFORE);
    }

    private static function day(\DateTimeImmutable $at, int $daysLater): \DateTimeImmutable
    {
        return $at->setTimezone(new \DateTimeZone(self::ZONE))->modify(\sprintf('midnight %+d days', $daysLater));
    }
}
