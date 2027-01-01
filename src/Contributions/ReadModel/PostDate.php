<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Contributions\ValueObject\PieceStage;

/**
 * The stage of a guide or an Erfahrungsbericht by its publication date: none is a draft, one after today (Zurich, the
 * day the public pages go by) is scheduled.
 */
final class PostDate
{
    private const string ZONE = 'Europe/Zurich';

    /**
     * @param string $column the column `published_on`, a date
     */
    public static function stageSql(string $column): string
    {
        return \sprintf(
            "CASE WHEN %1\$s IS NULL THEN '%2\$s' WHEN %1\$s > (now() AT TIME ZONE '%5\$s')::date THEN '%3\$s' ELSE '%4\$s' END",
            $column,
            PieceStage::Draft->value,
            PieceStage::Scheduled->value,
            PieceStage::Published->value,
            self::ZONE,
        );
    }

    public static function read(mixed $date): ?\DateTimeImmutable
    {
        return \is_string($date) ? new \DateTimeImmutable($date, new \DateTimeZone(self::ZONE)) : null;
    }
}
