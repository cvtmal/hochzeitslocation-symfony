<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\Command\SaveExpertReport;
use App\Cms\ReadModel\ExpertReportEditorRow;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The Erfahrungsbericht editor's input (#22). The form checks shape and length; the slug's form,
 * the video link, a known venue and author and a readable cover are `SaveExpertReportHandler`'s,
 * whose exceptions name the field. A new report carries the token `0`, which the command never
 * sends.
 */
final class ExpertReportData
{
    use CarriesLoadedAt;

    public const int SLUG_MAX = 64;
    public const int TITLE_MAX = 120;
    public const int META_MAX = 320;
    public const int H1_MAX = 120;
    public const int INTRO_MAX = 5000;
    public const int BODY_MAX = 50000;
    public const int QUOTE_MAX = 300;
    /** Room for a pasted link's other parameters; the stored canonical link is far shorter. */
    public const int VIDEO_URL_MAX = 500;

    #[Assert\NotBlank(message: 'cms.expert_report.slug.required')]
    #[Assert\Length(max: self::SLUG_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $slug = null;

    #[Assert\Length(max: self::TITLE_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $title = null;

    #[Assert\Length(max: self::META_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $metaDescription = null;

    #[Assert\NotBlank(message: 'cms.expert_report.h1.required')]
    #[Assert\Length(max: self::H1_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $h1 = null;

    #[Assert\Length(max: self::INTRO_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $intro = null;

    #[Assert\NotBlank(message: 'cms.expert_report.body.required')]
    #[Assert\Length(max: self::BODY_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $body = null;

    #[Assert\Length(max: self::QUOTE_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $quote = null;

    /** Any link VideoLink reads; an unreadable one is `SaveExpertReportHandler`'s refusal. */
    #[Assert\Length(max: self::VIDEO_URL_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $videoUrl = null;

    /** `venues.number` as typed; the shape of `ValueObject\VenueNumber`, which keeps it an INTEGER. */
    #[Assert\NotBlank(message: 'cms.expert_report.venue.required')]
    #[Assert\Regex(pattern: '/\A[1-9]\d{0,8}\z/', message: 'cms.expert_report.venue.unknown', normalizer: 'mb_scrub')]
    public ?string $venueNumber = null;

    #[Assert\NotBlank(message: 'cms.expert_report.author.required')]
    public ?string $authorId = null;

    /** `Y-m-d`; empty: a draft. */
    public ?string $publishedOn = null;

    /** Checked by `VenuePhotoUpload::rule()` in the type; its client name made safe there (SafeClientName). */
    public ?UploadedFile $cover = null;

    public bool $removeCover = false;

    public static function fromRow(?ExpertReportEditorRow $row): self
    {
        $data = new self();
        $data->loadedAt = $row->loadedAt ?? '0';
        if (null === $row) {
            return $data;
        }
        $data->slug = $row->slug;
        $data->title = $row->title;
        $data->metaDescription = $row->metaDescription;
        $data->h1 = $row->h1;
        $data->intro = $row->intro;
        $data->body = $row->body;
        $data->quote = $row->quote;
        $data->videoUrl = $row->videoUrl;
        $data->venueNumber = (string) $row->venueNumber;
        $data->authorId = $row->authorId;
        $data->publishedOn = $row->publishedOn;

        return $data;
    }

    /**
     * Whether saving would change anything against `$loaded`: a text (compared trimmed, with CRLF
     * as LF and `''` as none), a new cover, or the removal of a cover that exists.
     */
    public function changes(self $loaded, bool $hasCover): bool
    {
        return null !== $this->cover || ($this->removeCover && $hasCover) || $this->texts() !== $loaded->texts();
    }

    /**
     * Call only after the form validated.
     */
    public function toCommand(?string $id): SaveExpertReport
    {
        return new SaveExpertReport(
            $id,
            (string) $this->slug,
            $this->title,
            $this->metaDescription,
            (string) $this->h1,
            $this->intro,
            (string) $this->body,
            $this->quote,
            $this->videoUrl,
            (int) $this->venueNumber,
            (string) $this->authorId,
            null === $this->publishedOn || '' === trim($this->publishedOn) ? null : $this->publishedOn,
            $this->cover?->getPathname(),
            $this->cover?->getMimeType(),
            $this->removeCover,
            null === $id ? null : $this->token(),
        );
    }

    /**
     * @return list<string>
     */
    private function texts(): array
    {
        return array_map(
            static fn (?string $text): string => trim(str_replace(["\r\n", "\r"], "\n", (string) $text)),
            [$this->slug, $this->title, $this->metaDescription, $this->h1, $this->intro, $this->body, $this->quote, $this->videoUrl, $this->venueNumber, $this->authorId, $this->publishedOn],
        );
    }
}
