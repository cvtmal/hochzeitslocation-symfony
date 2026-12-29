<?php

declare(strict_types=1);

namespace App\Seo;

use App\Search\ReadModel\ExpertReportView;
use App\Seo\ValueObject\PageMeta;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The meta of an Erfahrungsbericht (#22), as GuideMeta: the staff title when set, else
 * `expert_report.title` with the h1 through TitleChain (≤ 60); the staff meta description, else
 * `expert_report.description` built from the h1. Always indexable, canonical its own absolute URL,
 * `og:type` article.
 */
final class ExpertReportMeta
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urls,
        private readonly TitleChain $titles,
        #[Autowire('%site.name%')]
        private readonly string $site,
    ) {
    }

    public function for(ExpertReportView $report): PageMeta
    {
        $parameters = ['name' => $report->h1];
        $title = null !== $report->title && '' !== trim($report->title)
            ? trim($report->title)
            : $this->titles->fit([['expert_report.title', $parameters]], $report->h1);
        $description = null !== $report->metaDescription && '' !== trim($report->metaDescription)
            ? $report->metaDescription
            : $this->translator->trans('expert_report.description', $parameters + ['site' => $this->site], 'seo');

        return new PageMeta(
            $title,
            MetaDescription::fit($description),
            $this->urls->generate('expert_report', ['slug' => $report->slug], UrlGeneratorInterface::ABSOLUTE_URL),
            false,
            'article',
        );
    }
}
