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
     * @param list<string> $questions
     * @param string|null  $liveGuideId the guide made from this topic that is public today; the state is then
     *                                  Published, whatever is stored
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
        public ?string $liveGuideId = null,
    ) {
    }
}
