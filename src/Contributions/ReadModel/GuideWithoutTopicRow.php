<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

/**
 * A guide that no topic leads to, in the list of the Hochzeitstipps (#92).
 */
final readonly class GuideWithoutTopicRow
{
    public function __construct(
        public string $id,
        public string $h1,
        public string $authorName,
        public PieceProgress $progress,
    ) {
    }
}
