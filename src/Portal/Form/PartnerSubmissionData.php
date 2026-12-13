<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Portal\Command\SubmitPartner;
use App\Portal\ValueObject\PartnerCategory;
use App\Shared\Validator\CleanText;
use App\Venues\ValueObject\VenueKind;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The shape of the partner form on /backlink (#84, the form layer of the validation strategy). The message keys
 * are in the `validators` domain. The logo's `Image` rule sits on the field in `PartnerSubmissionType`, because
 * its pixel cap is a parameter (`MEDIA_MAX_PIXELS`).
 *
 * `site` holds the website; the name `website` is the honeypot's, as on the price page (#67). `PartnerSubmissionType`
 * trims it and prepends `https://` when it has no scheme before these rules run. `CleanText` runs before `Url` and
 * `Email`, which hand the value to their message: the ICU formatter throws on invalid UTF-8 in a parameter.
 *
 * `category` is `location:<VenueKind value>` or `service:<PartnerCategory value>`; `region` is a hub's id or
 * `schweiz` (`PartnerSubmissionType::WHOLE_COUNTRY`). `toCommand()` splits both into the command's fields.
 * The lengths are the widths of `partner_submissions`.
 */
final class PartnerSubmissionData
{
    public const string LOCATION_PREFIX = 'location:';
    public const string SERVICE_PREFIX = 'service:';
    public const string WHOLE_COUNTRY = 'schweiz';

    private const string CONTROL_CHARACTER = '/[\x00-\x1F\x7F]/';

    #[Assert\NotNull(message: 'partner_submission.logo.required')]
    public ?UploadedFile $logo = null;

    #[Assert\NotBlank(message: 'partner_submission.name.required')]
    #[Assert\Length(max: 120, maxMessage: 'partner_submission.name.too_long')]
    #[Assert\Sequentially(constraints: [
        new CleanText(),
        new Assert\Regex(pattern: self::CONTROL_CHARACTER, message: 'partner_submission.name.invalid', match: false),
    ])]
    public ?string $name = null;

    #[Assert\NotBlank(message: 'partner_submission.site.required')]
    #[Assert\Length(max: 255, maxMessage: 'partner_submission.site.too_long')]
    #[Assert\Sequentially(constraints: [
        new CleanText(),
        new Assert\Regex(pattern: self::CONTROL_CHARACTER, message: 'partner_submission.site.invalid', match: false),
        new Assert\Url(message: 'partner_submission.site.invalid', protocols: ['http', 'https'], requireTld: true, tldMessage: 'partner_submission.site.invalid'),
    ])]
    public ?string $site = null;

    #[Assert\NotBlank(message: 'partner_submission.email.required')]
    #[Assert\Length(max: 180, maxMessage: 'partner_submission.email.too_long')]
    #[Assert\Sequentially(constraints: [
        new CleanText(),
        new Assert\Email(message: 'partner_submission.email.invalid', mode: Assert\Email::VALIDATION_MODE_STRICT),
    ])]
    public ?string $email = null;

    #[Assert\NotBlank(message: 'partner_submission.category.required')]
    public ?string $category = null;

    #[Assert\NotBlank(message: 'partner_submission.region.required')]
    public ?string $region = null;

    public function partnerCategory(): PartnerCategory
    {
        $category = $this->category ?? '';
        if (str_starts_with($category, self::LOCATION_PREFIX)) {
            return PartnerCategory::Location;
        }
        if (str_starts_with($category, self::SERVICE_PREFIX)) {
            return PartnerCategory::from(substr($category, \strlen(self::SERVICE_PREFIX)));
        }

        throw new \LogicException('Validate the form before reading its category.');
    }

    /**
     * The kind of a location; null for a service.
     */
    public function venueKind(): ?VenueKind
    {
        $category = $this->category ?? '';

        return str_starts_with($category, self::LOCATION_PREFIX)
            ? VenueKind::from(substr($category, \strlen(self::LOCATION_PREFIX)))
            : null;
    }

    /**
     * The hub's id; null for the whole of Switzerland.
     */
    public function regionId(): ?string
    {
        return null === $this->region || self::WHOLE_COUNTRY === $this->region ? null : $this->region;
    }

    /**
     * Call only after the form validated. The MIME type is the one the server detects, never the client's.
     */
    public function toCommand(): SubmitPartner
    {
        $logo = $this->logo ?? throw new \LogicException('Validate the form before building its command.');
        if (null === $this->name || null === $this->site || null === $this->email) {
            throw new \LogicException('Validate the form before building its command.');
        }

        return new SubmitPartner(
            $this->name,
            $this->site,
            $this->email,
            $this->partnerCategory(),
            $this->venueKind(),
            $this->regionId(),
            $logo->getPathname(),
            (string) $logo->getMimeType(),
        );
    }
}
