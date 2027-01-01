<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Contributions\ValueObject\TopicState;

/**
 * One topic, for the back-office list and for its screen (R-103).
 */
final readonly class TopicRow
{
    /**
     * @param list<string>  $questions
     * @param TopicState    $state       as stored; what people see is the stage of `progress`
     * @param int           $invitations how many people were invited to write about it
     * @param PieceProgress $progress    with the guide that is furthest, when several were made from this topic
     */
    public function __construct(
        public string $id,
        public string $topic,
        public ?string $searchTerm,
        public int $searchesPerMonth,
        public string $wantedProfession,
        public string $workingTitle,
        public array $questions,
        public TopicState $state,
        public int $invitations,
        public PieceProgress $progress,
    ) {
    }
}
