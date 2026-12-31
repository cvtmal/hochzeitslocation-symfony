<?php

declare(strict_types=1);

namespace App\Contributions\Exception;

use App\Shared\Exception\DomainException;

/**
 * No topic has this id. The back office answers 404.
 */
final class TopicNotFound extends DomainException
{
    private function __construct(public readonly string $topicId)
    {
        parent::__construct(\sprintf('There is no topic "%s".', $topicId));
    }

    public static function forId(string $topicId): self
    {
        return new self($topicId);
    }
}
