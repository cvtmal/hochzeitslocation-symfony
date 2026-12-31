<?php

declare(strict_types=1);

namespace App\Contributions;

use App\Contributions\ReadModel\FileDetail;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Answers with the bytes of an uploaded file (#102, R-93). The caller has checked who asks.
 */
final class FileResponder
{
    public const string PREVIEW = 'vorschau';
    public const string ORIGINAL = 'original';
    public const string DOWNLOAD = 'herunterladen';

    /** Route requirements: what the person may ask for, and what staff may. */
    public const string PERSON_VARIANTS = self::PREVIEW.'|'.self::ORIGINAL;
    public const string STAFF_VARIANTS = self::PERSON_VARIANTS.'|'.self::DOWNLOAD;

    public function __construct(
        private readonly FileStore $store,
    ) {
    }

    /**
     * @return BinaryFileResponse|null null when the file is unfinished or deleted, or it or the preview asked for is not on disk
     */
    public function respond(FileDetail $file, string $variant): ?BinaryFileResponse
    {
        $isPreview = self::PREVIEW === $variant;
        $path = $isPreview
            ? $this->store->previewPath($file->invitationId, $file->storedName)
            : $this->store->path($file->invitationId, $file->storedName);
        if (!$file->isAvailable() || !is_file($path)) {
            return null;
        }

        $headers = ['Content-Type' => $isPreview ? 'image/jpeg' : $file->mimeType];
        if (!$isPreview) {
            $headers['Content-Disposition'] = HeaderUtils::makeDisposition(
                self::DOWNLOAD === $variant || !$file->opensInBrowser() ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE,
                $file->originalName,
                \sprintf('%s-%s', $file->kind->value, $file->storedName),
            );
        }

        // The type comes from the row, never guessed; `public` is the default of this class.
        return new BinaryFileResponse($path, headers: $headers, public: false);
    }
}
