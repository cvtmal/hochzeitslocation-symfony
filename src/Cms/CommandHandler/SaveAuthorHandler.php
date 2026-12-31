<?php

declare(strict_types=1);

namespace App\Cms\CommandHandler;

use App\Cms\Command\SaveAuthor;
use App\Cms\Entity\Author;
use App\Cms\Exception\AuthorNotFound;
use App\Cms\Exception\AuthorSlugTaken;
use App\Cms\Exception\AuthorStale;
use App\Cms\Exception\InvalidAuthor;
use App\Cms\Repository\AuthorRepository;
use App\Media\Exception\MissingOriginal;
use App\Media\Exception\UnreadableImage;
use App\Media\ImageVariantGenerator;
use App\Media\MediaPaths;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Uid\EntityId;
use App\Venues\Command\PurgeListingsCache;
use App\Venues\ValueObject\InstagramProfile;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;
use Symfony\Component\Uid\Uuid;

/**
 * Stores an author of guides (#80) and answers its id. The slug check runs first for a clear
 * error; uk_authors_slug decides under concurrency, mapped to AuthorSlugTaken by flushing here.
 *
 * A new photo runs through the S9 pipeline at upload time, as a partner logo does (#84): the
 * original goes to `MEDIA_ROOT/authors/<basename>.<ext>`, the variants to
 * `public/media/authors/<basename>-<width>.<format>`, under a basename fresh per upload so a
 * cached old photo never stands for the new one. Replaced and removed files stay on disk (P7).
 *
 * A revision that carries `loadedAt` is refused as stale when the author's `updated_at` (Unix
 * seconds) moved on since then. After the commit the listings are purged, the guide pages with
 * them.
 */
final class SaveAuthorHandler implements CommandHandlerInterface
{
    /** The accepted photo types and the extension each original is stored under (chk_authors_photo_extension). */
    public const array EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    /** chk_authors_slug; D: without it `$` also matches before a closing line feed. */
    private const string SLUG_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/D';
    /** The column's 64, also what an audit subject holds. */
    private const int MAX_SLUG_LENGTH = 64;
    private const int MAX_NAME_LENGTH = 120;
    private const int MAX_ROLE_LENGTH = 120;
    private const int MAX_BIO_LENGTH = 5000;
    private const int MAX_LINK_LENGTH = 255;
    private const int MAX_INSTAGRAM_LENGTH = 255;

    public function __construct(
        private readonly AuthorRepository $authors,
        private readonly ImageVariantGenerator $generator,
        private readonly MediaPaths $paths,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(SaveAuthor $command): string
    {
        $slug = $command->slug;
        if (1 !== preg_match(self::SLUG_PATTERN, $slug) || \strlen($slug) > self::MAX_SLUG_LENGTH) {
            throw InvalidAuthor::slugFormat($slug, self::MAX_SLUG_LENGTH);
        }
        $name = $this->text('name', $command->name, self::MAX_NAME_LENGTH) ?? throw InvalidAuthor::missing('name');
        $role = $this->text('role', $command->role, self::MAX_ROLE_LENGTH);
        $bio = $this->text('bio', $command->bio, self::MAX_BIO_LENGTH);
        $linkUrl = $this->linkUrl($command->linkUrl);
        $instagram = $this->instagram($command->instagram);
        $extension = null;
        if (null !== $command->photoPath) {
            $extension = self::EXTENSIONS[$command->photoMimeType ?? ''] ?? throw InvalidAuthor::photo();
        }

        $author = null;
        if (null !== $command->id) {
            $author = $this->find($command->id) ?? throw AuthorNotFound::forId($command->id);
            if (null !== $command->loadedAt && $author->updatedAt()->format('U') !== $command->loadedAt) {
                throw AuthorStale::forSlug($slug);
            }
        }
        $holder = $this->authors->findOneBySlug($slug);
        if (null !== $holder && $holder->id() !== $author?->id()) {
            throw AuthorSlugTaken::forSlug($slug);
        }

        if (null === $author) {
            $author = new Author($slug, $name, $role, $bio, $linkUrl, $instagram);
            $this->em->persist($author);
        } else {
            $author->revise($slug, $name, $role, $bio, $linkUrl, $instagram);
        }

        if (null !== $extension) {
            $this->replacePhoto($author, $command->photoPath, $extension);
        } elseif ($command->removePhoto && null !== $author->photo()) {
            $author->removePhoto();
        }

        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            throw AuthorSlugTaken::forSlug($slug);
        }

        $this->commandBus->dispatch(new PurgeListingsCache(), [new DispatchAfterCurrentBusStamp()]);

        return $author->id();
    }

    /**
     * SubmitPartnerHandler's pipeline (#84): copy the original, write the variants, drop the
     * copied original again when the generator fails.
     */
    private function replacePhoto(Author $author, string $upload, string $extension): void
    {
        $basename = EntityId::generate();
        $original = $this->paths->authorPhotoOriginal($basename, $extension);
        $directory = \dirname($original);
        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new \RuntimeException(\sprintf('Cannot create "%s".', $directory));
        }
        if (!@copy($upload, $original)) {
            throw new \RuntimeException(\sprintf('Cannot copy the photo to "%s".', $original));
        }

        try {
            $photo = $this->generator->generate($original, $this->paths->authorPhotoDirectory(), $basename);
        } catch (MissingOriginal|UnreadableImage $unreadable) {
            @unlink($original);

            throw InvalidAuthor::photo($unreadable);
        } catch (\Throwable $failure) {
            @unlink($original);

            throw $failure;
        }

        $author->replacePhoto($photo, $extension, $basename);
    }

    /**
     * The trimmed text, null for none. Postgres refuses invalid UTF-8 and a NUL.
     */
    private function text(string $field, ?string $value, int $max): ?string
    {
        if (null === $value) {
            return null;
        }
        if (!mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            throw InvalidAuthor::unreadable($field);
        }
        $value = trim($value);
        if (mb_strlen($value) > $max) {
            throw InvalidAuthor::tooLong($field, $max);
        }

        return '' === $value ? null : $value;
    }

    /**
     * An http or https address with a host, or none: the link becomes `sameAs` and an `<a href>`,
     * so `javascript:` and the like never get in.
     */
    private function linkUrl(?string $value): ?string
    {
        $url = $this->text('link', $value, self::MAX_LINK_LENGTH);
        if (null === $url) {
            return null;
        }
        $scheme = parse_url($url, \PHP_URL_SCHEME);
        $host = parse_url($url, \PHP_URL_HOST);
        if (!\is_string($scheme) || !\in_array(strtolower($scheme), ['http', 'https'], true) || !\is_string($host) || '' === $host || 1 === preg_match('/\s/u', $url)) {
            throw InvalidAuthor::linkUrl(self::MAX_LINK_LENGTH);
        }

        return $url;
    }

    /**
     * The full address of the profile, or none; an address that names no profile is refused.
     */
    private function instagram(?string $value): ?string
    {
        $profile = $this->text('instagram', $value, self::MAX_INSTAGRAM_LENGTH);

        return null === $profile ? null : (InstagramProfile::fromInput($profile)?->url() ?? throw InvalidAuthor::instagram());
    }

    /**
     * An id that is no UUID names no author; Postgres would refuse it as a `uuid` value.
     */
    private function find(string $id): ?Author
    {
        return Uuid::isValid($id) ? $this->authors->find($id) : null;
    }
}
