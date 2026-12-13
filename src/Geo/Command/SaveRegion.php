<?php

declare(strict_types=1);

namespace App\Geo\Command;

use App\Geo\ValueObject\RegionRule;
use App\Geo\ValueObject\RegionType;
use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Create a region (`$id` null) or change the one with that id. The handler answers the
 * region's id.
 */
final readonly class SaveRegion implements AuditableCommand
{
    public function __construct(
        public ?string $id,
        public string $slug,
        public string $name,
        public RegionType $type,
        public ?string $parentId,
        public string $mainKeyword,
        public bool $isLake,
        public bool $stated,
        public RegionRule $rule,
    ) {
    }

    /**
     * The slug, because a new region has no id yet; the handler keeps it within the 64
     * characters an audit subject holds.
     */
    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('region', $this->slug);
    }

    public function auditSummary(): array
    {
        return ['created' => null === $this->id, 'type' => $this->type->value];
    }
}
