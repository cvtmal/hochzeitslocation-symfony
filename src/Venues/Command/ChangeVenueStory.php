<?php

declare(strict_types=1);

namespace App\Venues\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * The CMS card "Fragen & Video" (#70): the YouTube or Vimeo link and, per locale, the three answers
 * (what makes the venue unique, the photo spot, a tip).
 */
final readonly class ChangeVenueStory implements AuditableCommand
{
    /**
     * @param list<string>                                                                              $changedFields
     * @param array<string, array{answerUnique: ?string, answerPhotoSpot: ?string, answerTip: ?string}> $answers       locale → answers
     */
    public function __construct(
        public int $venueNumber,
        public string $loadedAt,
        public array $changedFields,
        public ?string $videoUrl,
        public array $answers,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('venue', (string) $this->venueNumber);
    }

    public function auditSummary(): array
    {
        return ['changed' => $this->changedFields];
    }
}
