<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Portal\ValueObject\EntryAnswers;

/**
 * A screen of the first chapter (#97): its answers live in the entry draft until the location exists.
 */
interface EntryDraftData extends EntryScreenData
{
    public static function fromAnswers(EntryAnswers $answers): static;

    /**
     * @return array<string, scalar|null> the screen's own keys of `EntryAnswers`
     */
    public function answers(): array;
}
