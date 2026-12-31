<?php

declare(strict_types=1);

namespace App\Contributions\Command;

/**
 * The invited person has left a step of the questionnaire. Not audited: the audit log holds what staff do.
 */
final readonly class SaveStep
{
    /**
     * @param array<string, mixed> $answers     by field code, in the stored form; codes it does not name stay
     * @param int                  $currentStep the step to resume at, from 1
     */
    public function __construct(
        public string $invitationId,
        public array $answers,
        public int $currentStep,
    ) {
    }
}
