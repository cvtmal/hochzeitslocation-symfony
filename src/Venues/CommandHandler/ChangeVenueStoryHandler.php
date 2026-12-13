<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\ChangeVenueStory;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\VideoLink;
use App\Venues\VenueEditing;

/**
 * The video link and the three answers of #70. A link that is neither YouTube nor Vimeo is
 * VenueRuleViolation::videoHost(). Answers go to existing translations only, as the wedding texts do
 * (ChangeVenueWeddingFactsHandler); the texts card creates rows. Nothing here shows in a listing.
 */
final class ChangeVenueStoryHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueEditing $editing,
        private readonly VenueRepository $venues,
    ) {
    }

    public function __invoke(ChangeVenueStory $command): void
    {
        $venue = $this->editing->open($command->venueNumber, $command->loadedAt);

        try {
            $link = VideoLink::fromInput($command->videoUrl);
        } catch (\InvalidArgumentException) {
            throw VenueRuleViolation::videoHost();
        }
        $venue->changeVideo($link);

        $rows = $this->venues->translationsByLocale($venue);
        foreach ($command->answers as $locale => $answer) {
            ($rows[$locale] ?? null)?->answerQuestions($answer['answerUnique'], $answer['answerPhotoSpot'], $answer['answerTip']);
        }

        $this->editing->close($venue, purgeListings: false);
    }
}
