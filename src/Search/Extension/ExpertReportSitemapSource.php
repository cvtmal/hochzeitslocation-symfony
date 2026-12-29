<?php

declare(strict_types=1);

namespace App\Search\Extension;

use App\Search\ReadModel\ExpertReportQuery;
use App\Shared\Extension\SitemapSource;
use App\Shared\ValueObject\SitemapUrl;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Adds the Erfahrungsberichte (#22) to `/sitemap-pages.xml`: `/profi-empfehlungen` once a report is published, with
 * the newest report's `updated_at`, and every published report. Their authors come from GuideSitemapSource. The
 * priority puts them after the Ratgeber (-30).
 */
#[AsTaggedItem(priority: -35)]
final readonly class ExpertReportSitemapSource implements SitemapSource
{
    public function __construct(
        private UrlGeneratorInterface $urls,
        private ExpertReportQuery $reports,
        private ClockInterface $clock,
    ) {
    }

    public function urls(): iterable
    {
        $reports = $this->reports->sitemap($this->clock->now());
        if ([] === $reports) {
            return;
        }

        yield new SitemapUrl($this->urls->generate('expert_reports', [], UrlGeneratorInterface::ABSOLUTE_URL), max(array_column($reports, 'updatedAt')));
        foreach ($reports as $report) {
            yield new SitemapUrl($this->urls->generate('expert_report', ['slug' => $report['slug']], UrlGeneratorInterface::ABSOLUTE_URL), $report['updatedAt']);
        }
    }
}
