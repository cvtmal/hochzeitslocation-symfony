<?php

declare(strict_types=1);

namespace App\Contributions\Extension;

use App\Admin\Extension\RecordPanel;
use App\Contributions\ReadModel\PostOriginQuery;

/**
 * The way back from the editor of an Erfahrungsbericht to the answers it was made from (#92). `Cms` never sees this module.
 */
final readonly class ExpertReportOriginPanel implements RecordPanel
{
    public function __construct(
        private PostOriginQuery $origins,
    ) {
    }

    public function recordType(): string
    {
        return 'expert_report';
    }

    public function template(): string
    {
        return 'admin/contributions/_origin_panel.html.twig';
    }

    public function context(string $recordId): array
    {
        return ['origin' => $this->origins->ofExpertReport($recordId)];
    }

    public function priority(): int
    {
        return 100;
    }

    public function requiredRole(): string
    {
        return 'ROLE_EDITOR';
    }
}
