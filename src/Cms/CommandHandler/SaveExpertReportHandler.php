<?php

declare(strict_types=1);

namespace App\Cms\CommandHandler;

use App\Cms\ArticleImageStore;
use App\Cms\Command\SaveExpertReport;
use App\Cms\Entity\Author;
use App\Cms\Entity\ExpertReport;
use App\Cms\Exception\ExpertReportNotFound;
use App\Cms\Exception\ExpertReportSlugTaken;
use App\Cms\Exception\ExpertReportStale;
use App\Cms\Exception\InvalidExpertReport;
use App\Cms\Repository\AuthorRepository;
use App\Cms\Repository\ExpertReportRepository;
use App\Media\Exception\MissingOriginal;
use App\Media\Exception\UnreadableImage;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Uid\EntityId;
use App\Venues\Command\PurgeListingsCache;
use App\Venues\Command\PurgeVenueCache;
use App\Venues\Exception\VenueNotFound;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\VideoLink;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;
use Symfony\Component\Uid\Uuid;

/**
 * Stores an Erfahrungsbericht (#22) and answers its id. The slug check runs first for a clear
 * error; uk_expert_reports_slug decides under concurrency, mapped to ExpertReportSlugTaken by
 * flushing here. The slug is no root path, so ReservedPaths has no say.
 *
 * The venue may be unpublished: staff can prepare a report, the public page then shows no card.
 * A report without `publishedOn` is a draft. The cover goes where the article images go
 * (ArticleImageStore), under a fresh basename; replaced and removed files stay on disk.
 *
 * A revision that carries `loadedAt` is refused as stale when the report's `updated_at` (Unix
 * seconds) moved on since then. After the commit the listings are purged, the report pages and the
 * sitemap with them, and the page of the venue, on a change of venue both.
 */
final class SaveExpertReportHandler implements CommandHandlerInterface
{
    /** chk_expert_reports_slug; D: without it `$` also matches before a closing line feed. */
    private const string SLUG_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/D';
    /** The column's 64, also what an audit subject holds. */
    private const int MAX_SLUG_LENGTH = 64;
    private const int MAX_TITLE_LENGTH = 120;
    private const int MAX_META_DESCRIPTION_LENGTH = 320;
    private const int MAX_H1_LENGTH = 120;
    private const int MAX_INTRO_LENGTH = 5000;
    private const int MAX_BODY_LENGTH = 50000;
    private const int MAX_QUOTE_LENGTH = 300;

    public function __construct(
        private readonly ExpertReportRepository $reports,
        private readonly AuthorRepository $authors,
        private readonly VenueRepository $venues,
        private readonly ArticleImageStore $images,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(SaveExpertReport $command): string
    {
        $slug = $command->slug;
        if (1 !== preg_match(self::SLUG_PATTERN, $slug) || \strlen($slug) > self::MAX_SLUG_LENGTH) {
            throw InvalidExpertReport::slugFormat($slug, self::MAX_SLUG_LENGTH);
        }
        $title = $this->text('title', $command->title, self::MAX_TITLE_LENGTH);
        $metaDescription = $this->text('meta description', $command->metaDescription, self::MAX_META_DESCRIPTION_LENGTH);
        $h1 = $this->text('h1', $command->h1, self::MAX_H1_LENGTH) ?? throw InvalidExpertReport::missing('h1');
        $intro = $this->text('intro', $command->intro, self::MAX_INTRO_LENGTH);
        $body = $this->text('body', $command->body, self::MAX_BODY_LENGTH) ?? throw InvalidExpertReport::missing('body');
        $quote = $this->text('quote', $command->quote, self::MAX_QUOTE_LENGTH);
        $publishedOn = $this->date($command->publishedOn);
        $video = $this->video($command->videoUrl);
        $extension = null;
        if (null !== $command->coverPath) {
            $extension = SaveAuthorHandler::EXTENSIONS[$command->coverMimeType ?? ''] ?? throw InvalidExpertReport::cover();
        }
        $author = $this->author($command->authorId) ?? throw InvalidExpertReport::unknownAuthor($command->authorId);
        $venue = $this->venues->findOneBy(['number' => $command->venueNumber]) ?? throw VenueNotFound::forNumber($command->venueNumber);

        $report = null;
        $purged = [$venue->number()];
        if (null !== $command->id) {
            $report = $this->find($command->id) ?? throw ExpertReportNotFound::forId($command->id);
            if (null !== $command->loadedAt && $report->updatedAt()->format('U') !== $command->loadedAt) {
                throw ExpertReportStale::forSlug($slug);
            }
            $purged[] = $report->venue()->number();
        }
        $holder = $this->reports->findOneBySlug($slug);
        if (null !== $holder && $holder->id() !== $report?->id()) {
            throw ExpertReportSlugTaken::forSlug($slug);
        }

        if (null === $report) {
            $report = new ExpertReport($slug, $h1, $venue, $author, $title, $metaDescription, $intro, $body, $quote, $video, $publishedOn);
            $this->em->persist($report);
        } else {
            $report->revise($slug, $h1, $venue, $author, $title, $metaDescription, $intro, $body, $quote, $video, $publishedOn);
        }

        if (null !== $extension) {
            $this->replaceCover($report, $command->coverPath, $extension);
        } elseif ($command->removeCover) {
            $report->removeCover();
        }

        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            throw ExpertReportSlugTaken::forSlug($slug);
        }

        $this->commandBus->dispatch(new PurgeListingsCache(), [new DispatchAfterCurrentBusStamp()]);
        foreach (array_unique($purged) as $number) {
            $this->commandBus->dispatch(new PurgeVenueCache($number), [new DispatchAfterCurrentBusStamp()]);
        }

        return $report->id();
    }

    private function replaceCover(ExpertReport $report, string $upload, string $extension): void
    {
        $basename = EntityId::generate();
        try {
            $cover = $this->images->store($upload, $basename, $extension);
        } catch (MissingOriginal|UnreadableImage $unreadable) {
            throw InvalidExpertReport::cover($unreadable);
        }

        $report->replaceCover($cover, $extension, $basename);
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
            throw InvalidExpertReport::unreadable($field);
        }
        $value = trim($value);
        if (mb_strlen($value) > $max) {
            throw InvalidExpertReport::tooLong($field, $max);
        }

        return '' === $value ? null : $value;
    }

    /**
     * A real calendar day as `Y-m-d`, or none for a draft: `2026-02-30` is refused, not moved
     * to March.
     */
    private function date(?string $value): ?\DateTimeImmutable
    {
        if (null === $value || '' === trim($value)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (false === $date || $date->format('Y-m-d') !== $value) {
            throw InvalidExpertReport::publishedOn($value);
        }

        return $date;
    }

    private function video(?string $link): ?VideoLink
    {
        try {
            return VideoLink::fromInput($link);
        } catch (\InvalidArgumentException) {
            throw InvalidExpertReport::videoUrl();
        }
    }

    /**
     * An id that is no UUID names no author; Postgres would refuse it as a `uuid` value.
     */
    private function author(string $id): ?Author
    {
        return Uuid::isValid($id) ? $this->authors->find($id) : null;
    }

    private function find(string $id): ?ExpertReport
    {
        return Uuid::isValid($id) ? $this->reports->find($id) : null;
    }
}
