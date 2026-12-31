<?php

declare(strict_types=1);

namespace App\Factory;

use App\Contributions\Entity\Topic;
use App\Contributions\ValueObject\TopicState;
use App\Shared\Uid\EntityId;
use Symfony\Component\Clock\Clock;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * An open topic with two questions, beside the 21 the migration seeds. The clock follows `mockTime()`.
 *
 * @extends PersistentObjectFactory<Topic>
 */
final class TopicFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Topic::class;
    }

    public function inState(TopicState $state): self
    {
        return $this->afterInstantiate(static function (Topic $topic) use ($state): void {
            $topic->setState($state, Clock::get()->now());
        });
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(Instantiator::namedConstructor('create'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'id' => EntityId::generate(),
            'topic' => 'Musterthema',
            'searchTerm' => null,
            'searchesPerMonth' => 10,
            'wantedProfession' => 'Musterberuf',
            'workingTitle' => 'Musterthema: Was ein Profi rät',
            'questions' => ['Was kostet es?', 'Worauf achten Paare?'],
            'at' => Clock::get()->now(),
        ];
    }
}
