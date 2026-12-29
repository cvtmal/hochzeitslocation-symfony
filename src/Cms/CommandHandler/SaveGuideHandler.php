<?php

declare(strict_types=1);

namespace App\Cms\CommandHandler;

use App\Cms\Command\SaveGuide;
use App\Cms\Entity\Author;
use App\Cms\Entity\Guide;
use App\Cms\Exception\GuideNotFound;
use App\Cms\Exception\GuideSlugTaken;
use App\Cms\Exception\GuideStale;
use App\Cms\Exception\InvalidGuide;
use App\Cms\Repository\AuthorRepository;
use App\Cms\Repository\GuideRepository;
use App\Cms\ValueObject\StoredCriteria;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\PurgeListingsCache;
use App\Venues\ValueObject\VideoLink;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;
use Symfony\Component\Uid\Uuid;

/**
 * Stores a guide (#80) and answers its id. The slug check runs first for a clear error;
 * uk_guides_slug decides under concurrency, mapped to GuideSlugTaken by flushing here. The slug
 * `autor` is refused: /ratgeber/autor/… holds the author pages (chk_guides_slug).
 *
 * The criteria are stored as given once their shape is right (StoredCriteria::checked()):
 * whether they are a canonical query of `/locations` is not this handler's question, Cms may
 * not use Search. A guide without `publishedOn` is a draft.
 *
 * A revision that carries `loadedAt` is refused as stale when the guide's `updated_at` (Unix
 * seconds) moved on since then; a new guide has nothing to compare and ignores it.
 *
 * After the commit the listings are purged, the guide pages and the sitemap with them.
 */
final class SaveGuideHandler implements CommandHandlerInterface
{
    /** chk_guides_slug; D: without it `$` also matches before a closing line feed. */
    private const string SLUG_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/D';
    private const string RESERVED_SLUG = 'autor';
    /** The column's 64, also what an audit subject holds. */
    private const int MAX_SLUG_LENGTH = 64;
    private const int MAX_TITLE_LENGTH = 120;
    private const int MAX_META_DESCRIPTION_LENGTH = 320;
    private const int MAX_H1_LENGTH = 120;
    private const int MAX_LIST_HEADING_LENGTH = 120;
    /** The intro and an FAQ answer: Markdown in a TEXT column or in JSONB. */
    private const int MAX_TEXT_LENGTH = 5000;
    /** Guides are long-form (P1). */
    private const int MAX_BODY_LENGTH = 50000;
    private const int MAX_FAQ_ENTRIES = 20;
    private const int MAX_QUESTION_LENGTH = 200;

    public function __construct(
        private readonly GuideRepository $guides,
        private readonly AuthorRepository $authors,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(SaveGuide $command): string
    {
        $slug = $command->slug;
        if (1 !== preg_match(self::SLUG_PATTERN, $slug) || \strlen($slug) > self::MAX_SLUG_LENGTH) {
            throw InvalidGuide::slugFormat($slug, self::MAX_SLUG_LENGTH);
        }
        if (self::RESERVED_SLUG === $slug) {
            throw InvalidGuide::slugReserved($slug);
        }
        $title = $this->text('title', $command->title, self::MAX_TITLE_LENGTH);
        $metaDescription = $this->text('meta description', $command->metaDescription, self::MAX_META_DESCRIPTION_LENGTH);
        $h1 = $this->text('h1', $command->h1, self::MAX_H1_LENGTH) ?? throw InvalidGuide::missing('h1');
        $intro = $this->text('intro', $command->intro, self::MAX_TEXT_LENGTH);
        $body = $this->text('body', $command->body, self::MAX_BODY_LENGTH) ?? throw InvalidGuide::missing('body');
        $criteria = StoredCriteria::checked($command->criteria);
        $listHeading = $this->text('list heading', $command->listHeading, self::MAX_LIST_HEADING_LENGTH);
        $faq = $this->faq($command->faq);
        $publishedOn = $this->date($command->publishedOn);
        $video = $this->video($command->videoUrl);
        $author = $this->author($command->authorId) ?? throw InvalidGuide::unknownAuthor($command->authorId);

        $guide = null;
        if (null !== $command->id) {
            $guide = $this->find($command->id) ?? throw GuideNotFound::forId($command->id);
            if (null !== $command->loadedAt && $guide->updatedAt()->format('U') !== $command->loadedAt) {
                throw GuideStale::forSlug($slug);
            }
        }
        $holder = $this->guides->findOneBySlug($slug);
        if (null !== $holder && $holder->id() !== $guide?->id()) {
            throw GuideSlugTaken::forSlug($slug);
        }

        if (null === $guide) {
            $guide = new Guide($slug, $h1, $author, $title, $metaDescription, $intro, $body, $criteria, $listHeading, $faq, $publishedOn, $video);
            $this->em->persist($guide);
        } else {
            $guide->revise($slug, $h1, $author, $title, $metaDescription, $intro, $body, $criteria, $listHeading, $faq, $publishedOn, $video);
        }

        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            throw GuideSlugTaken::forSlug($slug);
        }

        $this->commandBus->dispatch(new PurgeListingsCache(), [new DispatchAfterCurrentBusStamp()]);

        return $guide->id();
    }

    /**
     * The trimmed text, null for none. Invalid UTF-8 cannot be encoded as JSON, and Postgres
     * refuses a NUL.
     */
    private function text(string $field, ?string $value, int $max): ?string
    {
        if (null === $value) {
            return null;
        }
        if (!self::isReadable($value)) {
            throw InvalidGuide::unreadable($field);
        }
        $value = trim($value);
        if (mb_strlen($value) > $max) {
            throw InvalidGuide::tooLong($field, $max);
        }

        return '' === $value ? null : $value;
    }

    private static function isReadable(string $value): bool
    {
        return mb_check_encoding($value, 'UTF-8') && !str_contains($value, "\0");
    }

    /**
     * @param array<mixed> $faq
     *
     * @return list<array{question: string, answer: string}>
     */
    private function faq(array $faq): array
    {
        if (!array_is_list($faq) || \count($faq) > self::MAX_FAQ_ENTRIES) {
            throw InvalidGuide::tooManyFaqEntries(self::MAX_FAQ_ENTRIES);
        }

        $checked = [];
        foreach ($faq as $index => $entry) {
            $checked[] = $this->faqEntry($entry) ?? throw InvalidGuide::faqEntry($index + 1);
        }

        return $checked;
    }

    /**
     * The trimmed question and answer, null when the entry is not exactly these two keys with
     * a text each.
     *
     * @return array{question: string, answer: string}|null
     */
    private function faqEntry(mixed $entry): ?array
    {
        if (!\is_array($entry) || 2 !== \count($entry)) {
            return null;
        }
        $question = $entry['question'] ?? null;
        $answer = $entry['answer'] ?? null;
        if (!\is_string($question) || !\is_string($answer) || !self::isReadable($question) || !self::isReadable($answer)) {
            return null;
        }
        $question = trim($question);
        $answer = trim($answer);
        if ('' === $question || '' === $answer || mb_strlen($question) > self::MAX_QUESTION_LENGTH || mb_strlen($answer) > self::MAX_TEXT_LENGTH) {
            return null;
        }

        return ['question' => $question, 'answer' => $answer];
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
            throw InvalidGuide::publishedOn($value);
        }

        return $date;
    }

    private function video(?string $link): ?VideoLink
    {
        try {
            return VideoLink::fromInput($link);
        } catch (\InvalidArgumentException) {
            throw InvalidGuide::videoUrl();
        }
    }

    /**
     * An id that is no UUID names no author; Postgres would refuse it as a `uuid` value.
     */
    private function author(string $id): ?Author
    {
        return Uuid::isValid($id) ? $this->authors->find($id) : null;
    }

    private function find(string $id): ?Guide
    {
        return Uuid::isValid($id) ? $this->guides->find($id) : null;
    }
}
