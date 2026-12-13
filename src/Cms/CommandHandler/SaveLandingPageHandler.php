<?php

declare(strict_types=1);

namespace App\Cms\CommandHandler;

use App\Cms\Command\SaveLandingPage;
use App\Cms\Entity\LandingPage;
use App\Cms\Entity\LandingPageSlugHistory;
use App\Cms\Exception\InvalidLandingPage;
use App\Cms\Exception\LandingPageSlugReserved;
use App\Cms\Exception\LandingPageSlugTaken;
use App\Cms\Exception\LandingPageStale;
use App\Cms\Repository\LandingPageRepository;
use App\Cms\Repository\LandingPageSlugHistoryRepository;
use App\Geo\Repository\RegionRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Routing\ReservedPaths;
use App\Shared\ValueObject\LandingPageType;
use App\Venues\Command\PurgeListingsCache;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;
use Symfony\Component\Uid\Uuid;

/**
 * Stores a landing page (#66) and answers its id. The slug check runs first for a clear
 * error; uk_landing_pages_slug decides under concurrency, mapped to LandingPageSlugTaken by
 * flushing here. Only the first slug segment is a path at the root of the site, so only it
 * is compared with the reserved paths. A two-segment slug is a combination page under a
 * region, and its second segment is the hall page's (#66: `zuerich/hochzeitssaal`).
 *
 * A slug change keeps the old slug in landing_page_slug_history (#76), so the old address
 * answers a 301: a slug in another page's history is taken, one in the page's own history is
 * taken back (its row goes), the venue order of VenueSlugs::moveTo().
 *
 * The criteria are stored as given once their shape is right: whether they are a canonical
 * query of `/locations` is not this handler's question, Cms may not use Search. No CHECK
 * says they are a JSON object, so the shape check here is the only guard.
 *
 * A revision that carries `loadedAt` is refused as stale when the page's `updated_at` (Unix
 * seconds) moved on since then; a new page has nothing to compare and ignores it.
 *
 * After the commit the listings are purged, the landing pages and the sitemap with them.
 */
final class SaveLandingPageHandler implements CommandHandlerInterface
{
    /** chk_landing_pages_slug; D: without it `$` also matches before a closing line feed. */
    private const string SLUG_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*(\/[a-z0-9]+(-[a-z0-9]+)*)?$/D';
    /** The second segment of every two-segment slug. */
    private const string COMBO_SEGMENT = 'hochzeitssaal';
    /** Not the column's 120: the slug is the audit row's subject id, which holds 64. */
    private const int MAX_SLUG_LENGTH = 64;
    private const int MAX_NAME_LENGTH = 120;
    private const int MAX_MAIN_KEYWORD_LENGTH = 120;
    private const int MAX_TITLE_LENGTH = 120;
    private const int MAX_META_DESCRIPTION_LENGTH = 320;
    private const int MAX_H1_LENGTH = 120;
    /** The intro, a section's body and an answer: Markdown in a TEXT column or in JSONB. */
    private const int MAX_TEXT_LENGTH = 5000;
    private const int MAX_SECTIONS = 3;
    private const int MAX_HEADING_LENGTH = 120;
    private const int MAX_FAQ_ENTRIES = 20;
    private const int MAX_QUESTION_LENGTH = 200;
    private const int MAX_PARENT_STEPS = 10;

    public function __construct(
        private readonly LandingPageRepository $pages,
        private readonly LandingPageSlugHistoryRepository $slugHistory,
        private readonly RegionRepository $regions,
        private readonly ReservedPaths $reservedPaths,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(SaveLandingPage $command): string
    {
        $slug = $command->slug;
        if (1 !== preg_match(self::SLUG_PATTERN, $slug) || \strlen($slug) > self::MAX_SLUG_LENGTH) {
            throw InvalidLandingPage::slugFormat($slug, self::MAX_SLUG_LENGTH);
        }
        $segments = explode('/', $slug);
        if (2 === \count($segments) && self::COMBO_SEGMENT !== $segments[1]) {
            throw InvalidLandingPage::comboSlug($slug, self::COMBO_SEGMENT);
        }
        $name = $this->text('name', $command->name, self::MAX_NAME_LENGTH) ?? throw InvalidLandingPage::name(self::MAX_NAME_LENGTH);
        $mainKeyword = $this->text('main keyword', $command->mainKeyword, self::MAX_MAIN_KEYWORD_LENGTH);
        $title = $this->text('title', $command->title, self::MAX_TITLE_LENGTH);
        $metaDescription = $this->text('meta description', $command->metaDescription, self::MAX_META_DESCRIPTION_LENGTH);
        $h1 = $this->text('h1', $command->h1, self::MAX_H1_LENGTH);
        $intro = $this->text('intro', $command->intro, self::MAX_TEXT_LENGTH);
        $criteria = $this->criteria($command->criteria);
        $sections = $this->sections($command->sections);
        $faq = $this->faq($command->faq);

        $type = $command->type;
        $this->refuseWrongShape($type, null !== $command->regionSlug, [] !== $criteria);

        if ($this->reservedPaths->isReserved($segments[0])) {
            throw LandingPageSlugReserved::forSlug($slug);
        }

        $page = null;
        if (null !== $command->id) {
            $page = $this->find($command->id) ?? throw InvalidLandingPage::unknown($command->id);
            if (null !== $command->loadedAt && $page->updatedAt()->format('U') !== $command->loadedAt) {
                throw LandingPageStale::forSlug($slug);
            }
        }
        $holder = $this->pages->findOneBySlug($slug);
        if (null !== $holder && $holder->id() !== $page?->id()) {
            throw LandingPageSlugTaken::forSlug($slug);
        }
        $former = $this->slugHistory->findOneBySlug($slug);
        if (null !== $former && $former->landingPage()->id() !== $page?->id()) {
            throw LandingPageSlugTaken::forSlug($slug);
        }

        $region = null;
        if (null !== $command->regionSlug) {
            $region = $this->regions->findOneBySlug($command->regionSlug) ?? throw InvalidLandingPage::unknownRegion($command->regionSlug);
        }

        $parent = null;
        if (null !== $command->parentSlug) {
            $parent = $this->pages->findOneBySlug($command->parentSlug) ?? throw InvalidLandingPage::unknownParent($command->parentSlug);
            $this->refuseParentLoop($page, $parent);
        }

        if (null === $page) {
            $page = new LandingPage($slug, $name, $type, $region, $criteria, $parent, $mainKeyword, $command->indexable, $title, $metaDescription, $h1, $intro, $sections, $faq);
            $this->em->persist($page);
        } else {
            $this->moveSlug($page, $slug);
            $page->revise($slug, $name, $type, $region, $criteria, $parent, $mainKeyword, $command->indexable, $title, $metaDescription, $h1, $intro, $sections, $faq);
        }

        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            throw LandingPageSlugTaken::forSlug($slug);
        }

        $this->commandBus->dispatch(new PurgeListingsCache(), [new DispatchAfterCurrentBusStamp()]);

        return $page->id();
    }

    /**
     * The history side of a slug change: the page's own history row of the new slug goes (it
     * is current again), the old slug becomes history.
     */
    private function moveSlug(LandingPage $page, string $newSlug): void
    {
        $oldSlug = $page->slug();
        if ($oldSlug === $newSlug) {
            return;
        }
        $this->slugHistory->deleteForPage($page, $newSlug);
        $this->em->persist(new LandingPageSlugHistory($page, $oldSlug));
    }

    /**
     * chk_landing_pages_shape: a region and a combination page have a region, every type but
     * a region page has criteria.
     */
    private function refuseWrongShape(LandingPageType $type, bool $hasRegion, bool $hasCriteria): void
    {
        $needsRegion = LandingPageType::Region === $type || LandingPageType::Combo === $type;
        if ($needsRegion && !$hasRegion) {
            throw InvalidLandingPage::regionRequired($type);
        }
        if (!$needsRegion && $hasRegion) {
            throw InvalidLandingPage::regionNotAllowed($type);
        }
        if (LandingPageType::Region === $type && $hasCriteria) {
            throw InvalidLandingPage::criteriaNotAllowed($type);
        }
        if (LandingPageType::Region !== $type && !$hasCriteria) {
            throw InvalidLandingPage::criteriaRequired($type);
        }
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
            throw InvalidLandingPage::unreadable($field);
        }
        $value = trim($value);
        if (mb_strlen($value) > $max) {
            throw InvalidLandingPage::tooLong($field, $max);
        }

        return '' === $value ? null : $value;
    }

    private static function isReadable(string $value): bool
    {
        return mb_check_encoding($value, 'UTF-8') && !str_contains($value, "\0");
    }

    /**
     * @param array<mixed> $criteria
     *
     * @return array<string, string|list<string>>
     */
    private function criteria(array $criteria): array
    {
        $checked = [];
        foreach ($criteria as $parameter => $value) {
            if (!\is_string($parameter) || !self::isCriterion($parameter)) {
                throw InvalidLandingPage::criteriaShape();
            }
            if (\is_string($value) && self::isCriterion($value)) {
                $checked[$parameter] = $value;

                continue;
            }
            if (!\is_array($value) || [] === $value || !array_is_list($value)) {
                throw InvalidLandingPage::criteriaShape();
            }
            $values = [];
            foreach ($value as $item) {
                if (!\is_string($item) || !self::isCriterion($item)) {
                    throw InvalidLandingPage::criteriaShape();
                }
                $values[] = $item;
            }
            $checked[$parameter] = $values;
        }

        return $checked;
    }

    private static function isCriterion(string $value): bool
    {
        return '' !== $value && self::isReadable($value);
    }

    /**
     * @param array<mixed> $sections
     *
     * @return list<array{heading: string, body: string}>
     */
    private function sections(array $sections): array
    {
        if (!array_is_list($sections) || \count($sections) > self::MAX_SECTIONS) {
            throw InvalidLandingPage::tooManySections(self::MAX_SECTIONS);
        }

        $checked = [];
        foreach ($sections as $index => $section) {
            [$heading, $body] = $this->pair($section, 'heading', self::MAX_HEADING_LENGTH, 'body') ?? throw InvalidLandingPage::section($index + 1);
            $checked[] = ['heading' => $heading, 'body' => $body];
        }

        return $checked;
    }

    /**
     * @param array<mixed> $faq
     *
     * @return list<array{question: string, answer: string}>
     */
    private function faq(array $faq): array
    {
        if (!array_is_list($faq) || \count($faq) > self::MAX_FAQ_ENTRIES) {
            throw InvalidLandingPage::tooManyFaqEntries(self::MAX_FAQ_ENTRIES);
        }

        $checked = [];
        foreach ($faq as $index => $entry) {
            [$question, $answer] = $this->pair($entry, 'question', self::MAX_QUESTION_LENGTH, 'answer') ?? throw InvalidLandingPage::faqEntry($index + 1);
            $checked[] = ['question' => $question, 'answer' => $answer];
        }

        return $checked;
    }

    /**
     * The two trimmed texts of a section or an FAQ entry, null when the item is not exactly
     * these two keys with a text each: a short line and a Markdown text.
     *
     * @return array{string, string}|null
     */
    private function pair(mixed $item, string $lineKey, int $lineMax, string $textKey): ?array
    {
        if (!\is_array($item) || 2 !== \count($item)) {
            return null;
        }
        $line = $item[$lineKey] ?? null;
        $text = $item[$textKey] ?? null;
        if (!\is_string($line) || !\is_string($text) || !self::isReadable($line) || !self::isReadable($text)) {
            return null;
        }
        $line = trim($line);
        $text = trim($text);
        if ('' === $line || '' === $text || mb_strlen($line) > $lineMax || mb_strlen($text) > self::MAX_TEXT_LENGTH) {
            return null;
        }

        return [$line, $text];
    }

    /**
     * An id that is no UUID names no page; Postgres would refuse it as a `uuid` value.
     */
    private function find(string $id): ?LandingPage
    {
        return Uuid::isValid($id) ? $this->pages->find($id) : null;
    }

    private function refuseParentLoop(?LandingPage $page, LandingPage $parent): void
    {
        $steps = 0;
        for ($ancestor = $parent; null !== $ancestor; $ancestor = $ancestor->parent()) {
            if ($ancestor->id() === $page?->id() || ++$steps > self::MAX_PARENT_STEPS) {
                throw InvalidLandingPage::parentLoop();
            }
        }
    }
}
