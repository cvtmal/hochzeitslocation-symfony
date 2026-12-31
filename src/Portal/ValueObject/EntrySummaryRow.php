<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * One line of the Übersicht: a point of the flow, the screen that changes it and its value, which is either `text` as
 * the manager typed it or a list of `terms`. `gap` is the code a missing value has when a submission needs it. The
 * label is `entry.summary.row.<code>`.
 */
final readonly class EntrySummaryRow
{
    /**
     * @param list<TranslatableInterface> $terms
     */
    public function __construct(
        public string $code,
        public EntryScreen $screen,
        public ?string $gap = null,
        public ?string $text = null,
        public array $terms = [],
    ) {
    }

    public function isFilled(): bool
    {
        return null !== $this->text || [] !== $this->terms;
    }
}
