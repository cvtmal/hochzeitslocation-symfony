<?php

declare(strict_types=1);

namespace App\Tests\Unit\Crm;

use App\Crm\ListingPhotoLook;
use App\Tests\Support\Crm\ListingPhotoResponses;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The one look of the listing photos (O-8): the 3:2 crop, corrections inside their limits, the same
 * bytes on a second run, and an original that is only read.
 */
final class ListingPhotoLookTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/listing-look-'.uniqid();
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        MediaFiles::removeDirectory($this->directory);
    }

    /**
     * @param int<1, max>           $width
     * @param int<2, max>           $height
     * @param array{0: int, 1: int} $expected
     */
    #[DataProvider('sizes')]
    public function test_the_crop_is_3_to_2_centred_and_never_enlarged(int $width, int $height, array $expected): void
    {
        $source = $this->write('source.jpg', ListingPhotoResponses::jpeg($width, $height));

        (new ListingPhotoLook())->apply($source, $this->directory.'/out/google.jpg');

        $size = getimagesize($this->directory.'/out/google.jpg');
        self::assertIsArray($size);
        self::assertSame($expected, [$size[0], $size[1]]);
        self::assertSame(\IMAGETYPE_JPEG, $size[2]);
    }

    /**
     * @return iterable<string, array{int<1, max>, int<2, max>, array{int, int}}>
     */
    public static function sizes(): iterable
    {
        yield '4:3 loses height' => [1600, 1200, [1600, 1066]];
        yield '16:9 loses width' => [1920, 1080, [1620, 1080]];
        yield '3:2 stays' => [1500, 1000, [1500, 1000]];
        yield 'a wide one is reduced' => [4096, 2304, [2048, 1365]];
        yield 'a small one is not enlarged' => [1200, 900, [1200, 800]];
    }

    public function test_the_same_input_gives_the_same_bytes_and_the_original_stays(): void
    {
        $bytes = ListingPhotoResponses::jpeg();
        $source = $this->write('source.jpg', $bytes);
        $look = new ListingPhotoLook();

        $look->apply($source, $this->directory.'/a.jpg');
        $look->apply($source, $this->directory.'/b.jpg');

        self::assertFileEquals($this->directory.'/a.jpg', $this->directory.'/b.jpg');
        self::assertSame($bytes, file_get_contents($source));
        self::assertNotSame($bytes, file_get_contents($this->directory.'/a.jpg'));
    }

    /**
     * @param int<0, 255> $red
     * @param int<0, 255> $green
     * @param int<0, 255> $blue
     */
    #[DataProvider('extremes')]
    public function test_every_correction_stays_inside_its_limit(int $red, int $green, int $blue): void
    {
        $image = imagecreatefromstring(TestImages::uniformJpeg(300, 200, $red, $green, $blue));
        self::assertInstanceOf(\GdImage::class, $image);

        $corrections = ListingPhotoLook::corrections($image);

        self::assertLessThanOrEqual(ListingPhotoLook::MAX_BRIGHTNESS, abs($corrections['brightness']));
        self::assertLessThanOrEqual(ListingPhotoLook::MAX_CONTRAST, abs($corrections['contrast']));
        foreach (['red', 'green', 'blue'] as $channel) {
            self::assertLessThanOrEqual(ListingPhotoLook::MAX_WHITE_BALANCE + ListingPhotoLook::WARMTH, abs($corrections[$channel]));
        }
    }

    /**
     * @return iterable<string, array{int<0, 255>, int<0, 255>, int<0, 255>}>
     */
    public static function extremes(): iterable
    {
        yield 'black' => [0, 0, 0];
        yield 'white' => [255, 255, 255];
        yield 'all blue' => [0, 0, 255];
        yield 'all red' => [255, 0, 0];
        yield 'mid grey' => [128, 128, 128];
    }

    public function test_a_dark_cool_picture_gets_lighter_and_warmer_and_a_neutral_one_only_the_warmth(): void
    {
        $dark = imagecreatefromstring(TestImages::uniformJpeg(300, 200, 40, 50, 70));
        $neutral = imagecreatefromstring(self::greyRamp());
        self::assertInstanceOf(\GdImage::class, $dark);
        self::assertInstanceOf(\GdImage::class, $neutral);

        $corrections = ListingPhotoLook::corrections($dark);
        self::assertSame(ListingPhotoLook::MAX_BRIGHTNESS, $corrections['brightness']);
        self::assertGreaterThan($corrections['blue'], $corrections['red']);

        $corrections = ListingPhotoLook::corrections($neutral);
        self::assertSame([ListingPhotoLook::WARMTH, 0, -ListingPhotoLook::WARMTH], [$corrections['red'], $corrections['green'], $corrections['blue']]);
        self::assertLessThanOrEqual(1, abs($corrections['brightness']));
    }

    public function test_the_preview_is_the_small_crop_and_a_broken_file_is_refused(): void
    {
        $look = new ListingPhotoLook();

        $size = getimagesizefromstring($look->preview($this->write('source.jpg', ListingPhotoResponses::jpeg(1600, 1200))));
        self::assertIsArray($size);
        self::assertSame([ListingPhotoLook::PREVIEW_WIDTH, 682], [$size[0], $size[1]]);

        $this->expectException(\RuntimeException::class);
        $look->preview($this->write('broken.jpg', 'kein Bild'));
    }

    /** A grey ramp from black to white: mean luma near the target, no colour cast. */
    private static function greyRamp(): string
    {
        $image = imagecreatetruecolor(256, 100);
        for ($x = 0; $x < 256; ++$x) {
            imageline($image, $x, 0, $x, 99, (int) imagecolorallocate($image, $x, $x, $x));
        }
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function write(string $name, string $bytes): string
    {
        file_put_contents($this->directory.'/'.$name, $bytes);

        return $this->directory.'/'.$name;
    }
}
