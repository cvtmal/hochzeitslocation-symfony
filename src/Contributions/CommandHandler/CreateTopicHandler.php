<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\CreateTopic;
use App\Contributions\Entity\Topic;
use App\Contributions\Repository\TopicRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

final class CreateTopicHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly TopicRepository $topics,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(CreateTopic $command): void
    {
        $this->topics->save(Topic::create(
            $command->id,
            $command->topic,
            $command->searchTerm,
            $command->searchesPerMonth,
            $command->wantedProfession,
            $command->workingTitle,
            $command->questions,
            $this->clock->now(),
        ));
    }
}
