<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

/**
 * The answers of one invitation, as stored: by field code, also those whose question is no longer asked.
 */
final readonly class SubmissionDetail
{
    /**
     * @param array<string, mixed> $answers
     * @param string|null          $expertReportId the draft made from the answers (#106)
     */
    public function __construct(
        public array $answers,
        public int $currentStep,
        public ?\DateTimeImmutable $submittedAt,
        public ?string $expertReportId = null,
    ) {
    }
}
