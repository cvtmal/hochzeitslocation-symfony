<?php

declare(strict_types=1);

namespace App\Cms\CommandHandler;

use App\Cms\ArticleImageStore;
use App\Cms\Command\UploadArticleImage;
use App\Cms\Entity\ArticleImage;
use App\Cms\Exception\InvalidArticleImage;
use App\Media\Exception\MissingOriginal;
use App\Media\Exception\UnreadableImage;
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
        private readonly ArticleImageStore $store,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function __invoke(UploadArticleImage $command): string
    {
        $extension = SaveAuthorHandler::EXTENSIONS[$command->mimeType] ?? throw InvalidArticleImage::unreadable();
        try {
            $image = $this->store->store($command->path, $command->basename, $extension);
        } catch (MissingOriginal|UnreadableImage $unreadable) {
            throw InvalidArticleImage::unreadable($unreadable);
        }

        $this->em->persist(new ArticleImage($command->basename, $extension, $image));

        return $command->basename;
    }
}
