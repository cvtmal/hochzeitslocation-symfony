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
     */
    public function __construct(
        public array $answers,
        public int $currentStep,
        public ?\DateTimeImmutable $submittedAt,
    ) {
    }
}
