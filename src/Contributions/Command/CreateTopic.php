<?php

declare(strict_types=1);

namespace App\Contributions\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Staff add a topic for a guide (R-103). The id comes from the caller, from EntityId::generate(). The values arrive
 * trimmed, the questions without empty rows.
 */
final readonly class CreateTopic implements AuditableCommand
{
    /**
     * @param list<string> $questions in the order the person sees them
     */
    public function __construct(
        public string $id,
        public string $topic,
        public ?string $searchTerm,
        public int $searchesPerMonth,
        public string $wantedProfession,
        public string $workingTitle,
        public array $questions,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('contribution_topic', $this->id);
    }

    public function auditSummary(): array
    {
        return ['topic' => $this->topic];
    }
}
