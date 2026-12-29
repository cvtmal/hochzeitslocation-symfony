<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * Another Erfahrungsbericht already has the slug (uk_expert_reports_slug).
 */
final class ExpertReportSlugTaken extends DomainException
{
    public static function forSlug(string $slug): self
    {
        return new self(\sprintf('The slug "%s" belongs to another expert report.', $slug));
    }
}
