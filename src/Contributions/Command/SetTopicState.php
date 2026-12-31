<?php

declare(strict_types=1);

namespace App\Contributions\Command;

use App\Contributions\ValueObject\TopicState;
use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Staff set the state of a topic by hand, also backwards (R-105).
 */
final readonly class SetTopicState implements AuditableCommand
{
    public function __construct(
        public string $id,
        public TopicState $state,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('contribution_topic', $this->id);
    }

    public function auditSummary(): array
    {
        return ['state' => $this->state->value];
    }
}
