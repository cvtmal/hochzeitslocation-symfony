<?php

declare(strict_types=1);

namespace App\Contributions\Exception;

use App\Shared\Exception\DomainException;

/**
 * A topic with invitations stays: their links and answers belong to it.
 */
final class TopicHasInvitations extends DomainException
{
    private function __construct(public readonly string $topicId)
    {
        parent::__construct(\sprintf('The topic "%s" has invitations.', $topicId));
    }

    public static function forTopic(string $topicId): self
    {
        return new self($topicId);
    }
}
