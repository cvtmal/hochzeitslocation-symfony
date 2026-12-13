<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Venues\Command\ChangeVenueStory;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Fragen und Video (#70, R-13): the video link, already the canonical YouTube or Vimeo link (`VenueStoryType`'s
 * transformer), and the three answers per locale that has a row (the handler writes no other), as the Hochzeit card.
 */
final class VenueStoryData implements VenueCardData
{
    use CarriesLoadedAt;

    public ?string $videoUrl = null;

    /** @var array<string, VenueLocaleStoryData> */
    #[Assert\Valid]
    public array $answers = [];

    public static function from(VenueEdit $edit): static
    {
        $data = new self();
        $data->loadedAt = $edit->loadedAt;
        $data->videoUrl = $edit->videoUrl;
        foreach ($edit->translations as $locale => $translation) {
            $data->answers[$locale] = VenueLocaleStoryData::from($translation);
        }

        return $data;
    }

    public function toCommand(int $venueNumber, VenueEdit $edit, array $changedFields): ChangeVenueStory
    {
        return new ChangeVenueStory(
            $venueNumber,
            $this->token(),
            $changedFields,
            $this->videoUrl,
            array_map(static fn (VenueLocaleStoryData $answers): array => $answers->toArray(), $this->answers),
        );
    }
}
