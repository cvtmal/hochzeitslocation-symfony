<?php

declare(strict_types=1);

namespace App\Cms\CommandHandler;

use App\Cms\Command\UploadArticleImage;
use App\Cms\Entity\ArticleImage;
use App\Cms\Exception\InvalidArticleImage;
use App\Media\Exception\MissingOriginal;
use App\Media\Exception\UnreadableImage;
use App\Media\ImageVariantGenerator;
use App\Media\MediaPaths;
use App\Shared\Messenger\CommandHandlerInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Stores an article image (#24.6) as SaveAuthorHandler does an author's photo: the original goes
 * to `MEDIA_ROOT/articles/<basename>.<ext>`, the variants to
 * `public/media/articles/<basename>-<width>.<format>`; a file the generator refuses leaves no
 * original. The size limits are the form's (VenuePhotoUpload), in front of gd. Nothing is purged:
 * no page shows the image before a guide that names it is saved.
 */
final class UploadArticleImageHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly ImageVariantGenerator $generator,
        private readonly MediaPaths $paths,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function __invoke(UploadArticleImage $command): string
    {
        $extension = SaveAuthorHandler::EXTENSIONS[$command->mimeType] ?? throw InvalidArticleImage::unreadable();
        $original = $this->paths->articleImageOriginal($command->basename, $extension);
        $directory = \dirname($original);
        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new \RuntimeException(\sprintf('Cannot create "%s".', $directory));
        }
        if (!@copy($command->path, $original)) {
            throw new \RuntimeException(\sprintf('Cannot copy the image to "%s".', $original));
        }

        try {
            $image = $this->generator->generate($original, $this->paths->articleImageDirectory(), $command->basename);
        } catch (MissingOriginal|UnreadableImage $unreadable) {
            @unlink($original);

            throw InvalidArticleImage::unreadable($unreadable);
        } catch (\Throwable $failure) {
            @unlink($original);

            throw $failure;
        }

        $this->em->persist(new ArticleImage($command->basename, $extension, $image));

        return $command->basename;
    }
}
