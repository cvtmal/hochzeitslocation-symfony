<?php

declare(strict_types=1);

namespace App\Portal\ReadModel;

use App\Portal\ValueObject\EntryAnswers;
use App\Portal\ValueObject\EntryScreen;

/**
 * An entry draft (#97): its answers and the screen it goes on with.
 */
final readonly class EntryDraftView
{
    public function __construct(
        public string $id,
        public EntryScreen $screen,
        public EntryAnswers $answers,
    ) {
    }
}
