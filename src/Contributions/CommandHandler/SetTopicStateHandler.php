<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\SetTopicState;
use App\Contributions\Exception\TopicNotFound;
use App\Contributions\Repository\TopicRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

final class SetTopicStateHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly TopicRepository $topics,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @throws TopicNotFound
     */
    public function __invoke(SetTopicState $command): void
    {
        $this->topics->get($command->id)->setState($command->state, $this->clock->now());
    }
}
