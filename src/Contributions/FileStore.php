<?php

declare(strict_types=1);

namespace App\Contributions;

use App\Cms\VenuePhotoUpload;
use App\Media\ImageVariantGenerator;
use App\Media\ValueObject\ImageFormat;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The bytes of the uploaded files (#102, S30), outside the document root: `<root>/<invitation id>/<file id>.<ext>`,
 * and for a picture gd can read a small `<file id>.preview.jpg`. No client text is part of a path.
 */
final class FileStore
{
    /** By detected type. HEIC and HEIF are what iPhones take. */
    public const array EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/heic' => 'heic',
        'image/heif' => 'heif',
    ];

    /** By detected type. Apart from `EXTENSIONS`, whose keys the photo field accepts. */
    public const array VIDEO_EXTENSIONS = [
        'video/mp4' => 'mp4',
        'video/x-m4v' => 'mp4',
        'video/quicktime' => 'mov',
        'video/webm' => 'webm',
    ];

    /** gd holds a decoded JPEG or WebP at about 5 bytes a pixel, and a web request has 256 MB. */
    public const int MAX_PREVIEW_PIXELS = 40_000_000;

    /** A PNG with transparency needs 7 to 8 bytes a pixel: 27 megapixels already take 226 of the 256 MB. */
    public const int MAX_PNG_PIXELS = 25_000_000;

    private const array PREVIEW_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(
        #[Autowire('%app.contributions_root%')]
        private readonly string $root,
        private readonly VenuePhotoUpload $photoUpload,
    ) {
    }

    /**
     * Copies the file into place and makes its preview. A preview that fails is left out; the file counts.
     *
     * @param string $storedName `<file id>.<ext>`
     *
     * @throws \RuntimeException when the file cannot be written
     */
    public function put(string $invitationId, string $storedName, string $source, string $mimeType): void
    {
        $this->makeDirectory($invitationId);

        $target = $this->path($invitationId, $storedName);
        $tmp = $target.'.tmp';
        if (!@copy($source, $tmp) || !@rename($tmp, $target)) {
            @unlink($tmp);

            throw new \RuntimeException(\sprintf('Cannot copy "%s" to "%s".', $source, $target));
        }

        $this->makePreview($invitationId, $storedName, $mimeType);
    }

    /**
     * Writes a piece of a video at its offset (#105). Bytes behind the offset are cut off first: they come from a piece
     * that was written but never recorded.
     *
     * @param int $maxBytes more than that is not taken from the piece
     *
     * @return int the bytes written
     *
     * @throws \RuntimeException when the piece cannot be read or not be written in full
     */
    public function append(string $invitationId, string $storedName, int $offset, string $source, int $maxBytes): int
    {
        $this->makeDirectory($invitationId);

        $target = $this->path($invitationId, $storedName);
        $in = @fopen($source, 'r');
        $out = @fopen($target, 'c+');
        try {
            if (false === $in || false === $out || $offset < 0 || !ftruncate($out, $offset) || 0 !== fseek($out, $offset)) {
                throw new \RuntimeException(\sprintf('Cannot append "%s" to "%s".', $source, $target));
            }

            $written = @stream_copy_to_stream($in, $out, $maxBytes);
            if (!fflush($out) || $written !== min((int) filesize($source), $maxBytes)) {
                throw new \RuntimeException(\sprintf('Cannot write all of "%s" to "%s".', $source, $target));
            }

            return $written;
        } finally {
            if (false !== $in) {
                fclose($in);
            }
            if (false !== $out) {
                fclose($out);
            }
        }
    }

    public function path(string $invitationId, string $storedName): string
    {
        return $this->directory($invitationId).'/'.$storedName;
    }

    /**
     * Where the preview lies when there is one.
     */
    public function previewPath(string $invitationId, string $storedName): string
    {
        return $this->path($invitationId, pathinfo($storedName, \PATHINFO_FILENAME).'.preview.jpg');
    }

    /**
     * Deletes a file and its preview; nothing happens when they are missing.
     */
    public function remove(string $invitationId, string $storedName): void
    {
        @unlink($this->path($invitationId, $storedName));
        @unlink($this->previewPath($invitationId, $storedName));
    }

    /**
     * Deletes everything of an invitation; nothing happens when it has no files.
     */
    public function removeAll(string $invitationId): void
    {
        $directory = $this->directory($invitationId);
        foreach (glob($directory.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($directory);
    }

    public static function hasTooManyPixels(int $width, int $height, string $mimeType): bool
    {
        return $width * $height > ('image/png' === $mimeType ? self::MAX_PNG_PIXELS : self::MAX_PREVIEW_PIXELS);
    }

    private function directory(string $invitationId): string
    {
        return $this->root.'/'.$invitationId;
    }

    private function makeDirectory(string $invitationId): void
    {
        $directory = $this->directory($invitationId);
        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new \RuntimeException(\sprintf('Cannot create "%s".', $directory));
        }
    }

    private function makePreview(string $invitationId, string $storedName, string $mimeType): void
    {
        $file = $this->path($invitationId, $storedName);
        $size = \in_array($mimeType, self::PREVIEW_TYPES, true) ? @getimagesize($file) : false;
        if (false === $size || self::hasTooManyPixels($size[0], $size[1], $mimeType) || $this->photoUpload->hasTooManyScans($file, $mimeType)) {
            return;
        }

        $directory = $this->directory($invitationId);
        $basename = pathinfo($storedName, \PATHINFO_FILENAME).'.tmp';
        try {
            $image = new ImageVariantGenerator([ImageFormat::Jpeg])->generate($file, $directory, $basename);
            rename(\sprintf('%s/%s-%d.jpg', $directory, $basename, $image->variants->widths[0]), $this->previewPath($invitationId, $storedName));
        } catch (\Throwable) {
            // The person's photo is stored; staff can still download it.
        } finally {
            foreach (glob($directory.'/'.$basename.'-*') ?: [] as $leftover) {
                @unlink($leftover);
            }
        }
    }
}
