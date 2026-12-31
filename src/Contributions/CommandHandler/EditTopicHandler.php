<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\EditTopic;
use App\Contributions\Exception\TopicNotFound;
use App\Contributions\Repository\TopicRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

final class EditTopicHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly TopicRepository $topics,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @throws TopicNotFound
     */
    public function __invoke(EditTopic $command): void
    {
        $this->topics->get($command->id)->edit(
            $command->topic,
            $command->searchTerm,
            $command->searchesPerMonth,
            $command->wantedProfession,
            $command->workingTitle,
            $command->questions,
            $this->clock->now(),
        );
    }
}
