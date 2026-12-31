<?php

declare(strict_types=1);

namespace App\Portal\Command;

use App\Portal\ValueObject\EntryScreen;

/**
 * Keeps one screen's answers in the draft (#97) and the screen the entry goes on with.
 */
final readonly class SaveEntryDraft
{
    /**
     * @param array<string, scalar|null> $answers the saved screen's own keys of `EntryAnswers`; null takes an answer back
     */
    public function __construct(
        public string $draftId,
        public string $portalUserId,
        public array $answers,
        public EntryScreen $screen,
    ) {
    }
}
