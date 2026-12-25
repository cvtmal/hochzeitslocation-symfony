<?php

declare(strict_types=1);

namespace App\Crm;

/**
 * The one look of every listing photo (owner decision O-8): the same 3:2 crop and the same light
 * correction of brightness, contrast and white balance, a touch warm to sit with the brand's colours. Each
 * step is clamped, so a picture stays natural and shows the venue as it is: no filter, no overlay, no
 * retouching. Only the downloaded listing photos go through it; the photos of other venues and later
 * uploads stay as they are.
 *
 * Same input, same output: the statistics come from a fixed-size reduction and every step is plain gd.
 * The original in the cache is only read, so the values below can change and be applied again without a
 * new download (`app:crm:download-listing-photos --relook`). All values live here.
 */
final class ListingPhotoLook
{
    /** Landscape 3:2, centred. */
    public const int RATIO_WIDTH = 3;
    public const int RATIO_HEIGHT = 2;

    /** Wider pictures are reduced to this; none is enlarged. */
    public const int MAX_WIDTH = 2048;
    public const int JPEG_QUALITY = 88;

    /** The picture the judge sees: the crop as it will be shown, small. */
    public const int PREVIEW_WIDTH = 1024;
    public const int PREVIEW_QUALITY = 80;

    /** The common target, on gd's 0–255 scale: mean luma and its spread. */
    public const float TARGET_LUMA = 128.0;
    public const float TARGET_SPREAD = 58.0;

    /** How far towards the target a picture is moved (0 = not at all, 1 = fully), and the most each step may do. */
    public const float STRENGTH = 0.5;
    public const int MAX_BRIGHTNESS = 14;
    public const int MAX_CONTRAST = 8;
    public const int MAX_WHITE_BALANCE = 5;

    /** Added to red and taken from blue after the white balance. */
    public const int WARMTH = 3;

    private const int SAMPLE_WIDTH = 48;
    private const int SAMPLE_HEIGHT = 32;

    /**
     * Writes the cropped and corrected picture as a progressive JPEG, through a temporary name.
     *
     * @throws \RuntimeException when the source is no image gd can read
     */
    public function apply(string $source, string $target): void
    {
        $image = self::crop(self::read($source), self::MAX_WIDTH);
        self::correct($image);

        $directory = \dirname($target);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException(\sprintf('Cannot create "%s".', $directory));
        }
        $temporary = $directory.'/.'.basename($target).'.'.bin2hex(random_bytes(4));
        imageinterlace($image, true);
        if (!imagejpeg($image, $temporary, self::JPEG_QUALITY) || !rename($temporary, $target)) {
            @unlink($temporary);

            throw new \RuntimeException(\sprintf('Cannot write "%s".', $target));
        }
    }

    /**
     * The crop alone, small, as JPEG bytes: what the judge looks at, so it sees what a visitor will.
     *
     * @throws \RuntimeException when the source is no image gd can read
     */
    public function preview(string $source): string
    {
        $image = self::crop(self::read($source), self::PREVIEW_WIDTH);
        ob_start();
        imagejpeg($image, null, self::PREVIEW_QUALITY);

        return (string) ob_get_clean();
    }

    /**
     * The corrections a picture gets, for the tests and the contact sheet: gd's brightness and contrast
     * values and the offsets per channel.
     *
     * @return array{brightness: int, contrast: int, red: int, green: int, blue: int}
     */
    public static function corrections(\GdImage $image): array
    {
        $sample = imagecreatetruecolor(self::SAMPLE_WIDTH, self::SAMPLE_HEIGHT);
        imagecopyresampled($sample, $image, 0, 0, 0, 0, self::SAMPLE_WIDTH, self::SAMPLE_HEIGHT, imagesx($image), imagesy($image));

        $sum = ['r' => 0, 'g' => 0, 'b' => 0];
        $lumas = [];
        for ($y = 0; $y < self::SAMPLE_HEIGHT; ++$y) {
            for ($x = 0; $x < self::SAMPLE_WIDTH; ++$x) {
                $rgb = (int) imagecolorat($sample, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $sum['r'] += $r;
                $sum['g'] += $g;
                $sum['b'] += $b;
                $lumas[] = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
            }
        }
        $count = \count($lumas);
        $mean = array_sum($lumas) / $count;
        $spread = sqrt(array_sum(array_map(static fn (float $luma): float => ($luma - $mean) ** 2, $lumas)) / $count);
        $red = $sum['r'] / $count;
        $green = $sum['g'] / $count;
        $blue = $sum['b'] / $count;
        $grey = ($red + $green + $blue) / 3;

        $towards = static fn (float $difference, int $limit): int => (int) round(max(-$limit, min($limit, $difference * self::STRENGTH)));

        return [
            'brightness' => $towards(self::TARGET_LUMA - $mean, self::MAX_BRIGHTNESS),
            // gd: a negative value raises the contrast.
            'contrast' => -$towards((self::TARGET_SPREAD - $spread) / self::TARGET_SPREAD * 100, self::MAX_CONTRAST),
            'red' => $towards($grey - $red, self::MAX_WHITE_BALANCE) + self::WARMTH,
            'green' => $towards($grey - $green, self::MAX_WHITE_BALANCE),
            'blue' => $towards($grey - $blue, self::MAX_WHITE_BALANCE) - self::WARMTH,
        ];
    }

    private static function correct(\GdImage $image): void
    {
        $corrections = self::corrections($image);
        imagefilter($image, \IMG_FILTER_BRIGHTNESS, $corrections['brightness']);
        imagefilter($image, \IMG_FILTER_CONTRAST, $corrections['contrast']);
        imagefilter($image, \IMG_FILTER_COLORIZE, $corrections['red'], $corrections['green'], $corrections['blue']);
    }

    /** The centred 3:2 part, reduced to $maxWidth when it is wider. */
    private static function crop(\GdImage $source, int $maxWidth): \GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $cropWidth = min($width, intdiv($height * self::RATIO_WIDTH, self::RATIO_HEIGHT));
        $cropHeight = min($height, intdiv($cropWidth * self::RATIO_HEIGHT, self::RATIO_WIDTH));
        $targetWidth = max(1, min($cropWidth, $maxWidth));
        $targetHeight = max(1, intdiv($targetWidth * self::RATIO_HEIGHT, self::RATIO_WIDTH));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagecopyresampled($canvas, $source, 0, 0, intdiv($width - $cropWidth, 2), intdiv($height - $cropHeight, 2), $targetWidth, $targetHeight, $cropWidth, $cropHeight);

        return $canvas;
    }

    private static function read(string $file): \GdImage
    {
        $bytes = is_file($file) ? file_get_contents($file) : false;
        $image = false === $bytes || '' === $bytes ? false : @imagecreatefromstring($bytes);
        if (false === $image) {
            throw new \RuntimeException(\sprintf('"%s" is not an image.', basename($file)));
        }

        return $image;
    }
}
