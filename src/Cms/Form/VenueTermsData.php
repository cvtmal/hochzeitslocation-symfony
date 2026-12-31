<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Venues\Command\ChangeVenueTerms;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Merkmale (D16; #59 D3, D4): the Haupt-Art, up to three weitere Arten, Lage with its main setting, Stil, the
 * Apéro-Location switch and the five other filter groups. The card asks for the Haupt-Art on every save. The
 * handler repeats the kind rules, the free kind of #96 included (a text goes with `special` only); the main setting must be among the selected ones (`ContentReader`'s rule;
 * `VenueTermSet` treats a violation as a programming error).
 */
final class VenueTermsData implements VenueCardData
{
    use CarriesLoadedAt;

    /** The groups this card owns, the same as `ChangeVenueTermsHandler::GROUPS` (pinned by a test). */
    public const array GROUPS = [
        TermGroup::Setting,
        TermGroup::Kind,
        TermGroup::Style,
        TermGroup::Infrastructure,
        TermGroup::Technology,
        TermGroup::Surroundings,
    ];

    /** The same as `ChangeVenueTermsHandler::MAX_KINDS` (pinned by a test). */
    public const int MAX_KINDS = 3;

    #[Assert\NotNull(message: 'cms.venue.terms.main_kind_required')]
    public ?VenueKind $mainKind = null;

    /** @var array<string, VenueLocaleTermsData> */
    #[Assert\Valid]
    public array $texts = [];

    /** @var array<string, list<string>> TermGroup value → selected codes */
    #[Assert\Collection(
        fields: ['kind' => new Assert\Count(max: self::MAX_KINDS, maxMessage: 'cms.venue.terms.too_many_kinds')],
        allowExtraFields: true,
        allowMissingFields: true,
    )]
    public array $terms = [];

    public ?string $mainSetting = null;

    public bool $aperoLocation = false;

    public static function from(VenueEdit $edit): static
    {
        $data = new self();
        $data->loadedAt = $edit->loadedAt;
        $data->mainKind = $edit->mainKind;
        foreach ($edit->translations as $locale => $translation) {
            $data->texts[$locale] = VenueLocaleTermsData::from($translation);
        }
        foreach (self::GROUPS as $group) {
            $data->terms[$group->value] = $edit->terms[$group->value] ?? [];
        }
        $data->mainSetting = $edit->mainTerms[TermGroup::Setting->value] ?? null;
        $data->aperoLocation = $edit->aperoLocation;

        return $data;
    }

    public function toCommand(int $venueNumber, VenueEdit $edit, array $changedFields): ChangeVenueTerms
    {
        return new ChangeVenueTerms(
            $venueNumber,
            $this->token(),
            $changedFields,
            $this->terms,
            [TermGroup::Setting->value => $this->mainSetting],
            $this->mainKind,
            $this->aperoLocation,
            array_map(static fn (VenueLocaleTermsData $texts): ?string => $texts->customKind, $this->texts),
        );
    }

    #[Assert\Callback]
    public function validateRules(ExecutionContextInterface $context): void
    {
        if (null !== $this->mainKind && VenueKind::Special !== $this->mainKind) {
            foreach ($this->texts as $locale => $texts) {
                if (null !== $texts->customKind) {
                    $context->buildViolation('cms.venue.terms.custom_kind_needs_special')->atPath('texts['.$locale.'].customKind')->addViolation();
                }
            }
        }
        if (null !== $this->mainKind && \in_array($this->mainKind->value, $this->terms[TermGroup::Kind->value] ?? [], true)) {
            $context->buildViolation('cms.venue.terms.main_kind_among_kinds')->atPath('terms['.TermGroup::Kind->value.']')->addViolation();
        }
        if (null !== $this->mainSetting && !\in_array($this->mainSetting, $this->terms[TermGroup::Setting->value] ?? [], true)) {
            $context->buildViolation('cms.venue.terms.main_not_selected')->atPath('mainSetting')->addViolation();
        }
    }
}
