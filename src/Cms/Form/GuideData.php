<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\Command\SaveGuide;
use App\Cms\Exception\InvalidGuide;
use App\Cms\ReadModel\GuideEditorRow;
use App\Cms\ValueObject\StoredCriteria;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The guide editor's input (#80). The form checks shape and length (P1) and that the venue
 * list's address parses (StoredCriteria); the slug's form, a known author and the date are
 * also `SaveGuideHandler`'s, whose `InvalidGuide` names the field. The FAQ is fixed rows, the
 * shape of `VenuePartnersData`: the stored entries, then blank rows, at most `FAQ_MAX`. A new
 * guide carries the token `0`, which the command never sends.
 */
final class GuideData
{
    use CarriesLoadedAt;

    public const int SLUG_MAX = 64;
    public const int TITLE_MAX = 120;
    public const int META_MAX = 320;
    public const int H1_MAX = 120;
    public const int INTRO_MAX = 5000;
    public const int BODY_MAX = 50000;
    public const int LIST_HEADING_MAX = 120;
    public const int CRITERIA_MAX = 2000;
    /** Room for a pasted link's other parameters; the stored canonical link is far shorter. */
    public const int VIDEO_URL_MAX = 500;
    public const int FAQ_MAX = 20;
    /** Blank FAQ rows offered below the stored entries. */
    public const int BLANK_ROWS = 3;
    /** /ratgeber/autor/… holds the author pages (chk_guides_slug). */
    public const string RESERVED_SLUG = 'autor';

    #[Assert\NotBlank(message: 'cms.guide.slug.required')]
    #[Assert\Length(max: self::SLUG_MAX, maxMessage: 'cms.venue.too_long')]
    #[Assert\NotEqualTo(value: self::RESERVED_SLUG, message: 'cms.guide.slug.reserved')]
    public ?string $slug = null;

    #[Assert\Length(max: self::TITLE_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $title = null;

    #[Assert\Length(max: self::META_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $metaDescription = null;

    #[Assert\NotBlank(message: 'cms.guide.h1.required')]
    #[Assert\Length(max: self::H1_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $h1 = null;

    #[Assert\Length(max: self::INTRO_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $intro = null;

    #[Assert\NotBlank(message: 'cms.guide.body.required')]
    #[Assert\Length(max: self::BODY_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $body = null;

    /** A pasted address of `/locations` or its query; empty: no venue list. */
    #[Assert\Length(max: self::CRITERIA_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $criteria = null;

    #[Assert\Length(max: self::LIST_HEADING_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $listHeading = null;

    #[Assert\NotBlank(message: 'cms.guide.author.required')]
    public ?string $authorId = null;

    /** `Y-m-d`; empty: a draft. */
    public ?string $publishedOn = null;

    /** Any link VideoLink reads; an unreadable one is `SaveGuideHandler`'s refusal. */
    #[Assert\Length(max: self::VIDEO_URL_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $videoUrl = null;

    /** @var array<int, GuideFaqRowData> */
    #[Assert\Valid]
    public array $faqRows = [];

    public static function rowCount(?GuideEditorRow $row): int
    {
        return min(\count($row->faq ?? []) + self::BLANK_ROWS, self::FAQ_MAX);
    }

    public static function fromRow(?GuideEditorRow $row): self
    {
        $data = new self();
        $data->loadedAt = $row->loadedAt ?? '0';
        for ($index = 0, $count = self::rowCount($row); $index < $count; ++$index) {
            $entry = $row->faq[$index] ?? null;
            $data->faqRows[$index] = null === $entry
                ? GuideFaqRowData::blank($index + 1)
                : GuideFaqRowData::from($entry, $index + 1);
        }
        if (null === $row) {
            return $data;
        }
        $data->slug = $row->slug;
        $data->title = $row->title;
        $data->metaDescription = $row->metaDescription;
        $data->h1 = $row->h1;
        $data->intro = $row->intro;
        $data->body = $row->body;
        $data->criteria = StoredCriteria::toQueryString($row->criteria);
        $data->listHeading = $row->listHeading;
        $data->authorId = $row->authorId;
        $data->publishedOn = $row->publishedOn;
        $data->videoUrl = $row->videoUrl;

        return $data;
    }

    #[Assert\Callback]
    public function validateCriteria(ExecutionContextInterface $context): void
    {
        try {
            StoredCriteria::fromInput((string) $this->criteria);
        } catch (InvalidGuide) {
            $context->buildViolation('cms.guide.criteria.invalid')->atPath('criteria')->addViolation();
        }
    }

    /**
     * Whether saving would change anything against `$loaded`, compared as the command would
     * store it: texts trimmed with CRLF as LF and `''` as none, the criteria parsed, the FAQ
     * as its kept entries in their order. Call only after the form validated.
     */
    public function changes(self $loaded): bool
    {
        return self::canonical($this->toCommand(null)) !== self::canonical($loaded->toCommand(null));
    }

    /**
     * Call only after the form validated.
     */
    public function toCommand(?string $id): SaveGuide
    {
        return new SaveGuide(
            $id,
            (string) $this->slug,
            $this->title,
            $this->metaDescription,
            (string) $this->h1,
            $this->intro,
            (string) $this->body,
            StoredCriteria::fromInput((string) $this->criteria),
            $this->listHeading,
            array_map(static fn (GuideFaqRowData $row): array => $row->toArray(), $this->kept()),
            (string) $this->authorId,
            null === $this->publishedOn || '' === trim($this->publishedOn) ? null : $this->publishedOn,
            null === $id ? null : $this->token(),
            $this->videoUrl,
        );
    }

    /**
     * The kept FAQ rows by position, then by row.
     *
     * @return list<GuideFaqRowData>
     */
    private function kept(): array
    {
        $kept = array_filter($this->faqRows, static fn (GuideFaqRowData $row): bool => $row->isKept());
        uksort($kept, static fn (int $a, int $b): int => [$kept[$a]->position ?? \PHP_INT_MAX, $a] <=> [$kept[$b]->position ?? \PHP_INT_MAX, $b]);

        return array_values($kept);
    }

    private static function canonical(mixed $value): mixed
    {
        if (\is_object($value)) {
            $value = get_object_vars($value);
            unset($value['loadedAt']);
        }
        if (\is_array($value)) {
            return array_map(self::canonical(...), $value);
        }
        if (\is_string($value)) {
            $value = trim(str_replace(["\r\n", "\r"], "\n", $value));

            return '' === $value ? null : $value;
        }

        return $value;
    }
}
