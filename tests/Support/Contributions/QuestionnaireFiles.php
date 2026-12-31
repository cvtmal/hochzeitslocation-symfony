<?php

declare(strict_types=1);

namespace App\Tests\Support\Contributions;

/**
 * Bytes for the uploads of the questionnaire (#102) that gd cannot make.
 */
final class QuestionnaireFiles
{
    /**
     * finfo sees `image/heic`, gd and getimagesize() read nothing, as with an iPhone's photo.
     */
    public static function heic(): string
    {
        $box = static fn (string $type, string $data): string => pack('N', 8 + \strlen($data)).$type.$data;

        return $box('ftyp', "heic\0\0\0\0mif1heic").$box('mdat', 'no picture');
    }
}
