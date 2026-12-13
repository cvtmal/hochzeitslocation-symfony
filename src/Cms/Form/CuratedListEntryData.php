<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\Command\SaveCuratedListEntry;
use App\Cms\ReadModel\CuratedListEntryEdit;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One entry of Die schönsten (#81): its text and the entry's stale token as loaded.
 */
final class CuratedListEntryData
{
    use CarriesLoadedAt;

    #[Assert\NotBlank(message: 'cms.curated.text.required', normalizer: 'trim')]
    #[Assert\Length(max: CuratedListAddData::MAX_TEXT_LENGTH, maxMessage: 'cms.curated.too_long', normalizer: 'trim')]
    public ?string $text = null;

    public static function from(CuratedListEntryEdit $entry): self
    {
        $data = new self();
        $data->loadedAt = $entry->loadedAt;
        $data->text = $entry->text;

        return $data;
    }

    public function toCommand(string $id): SaveCuratedListEntry
    {
        return new SaveCuratedListEntry($id, (string) $this->text, $this->token());
    }
}
