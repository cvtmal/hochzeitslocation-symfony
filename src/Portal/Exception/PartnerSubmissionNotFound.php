<?php

declare(strict_types=1);

namespace App\Portal\Exception;

use App\Shared\Exception\DomainException;

/**
 * No partner submission has this id. The staff queue answers 404.
 */
final class PartnerSubmissionNotFound extends DomainException
{
    private function __construct(public readonly string $submissionId)
    {
        parent::__construct(\sprintf('There is no partner submission "%s".', $submissionId));
    }

    public static function forId(string $submissionId): self
    {
        return new self($submissionId);
    }
}
