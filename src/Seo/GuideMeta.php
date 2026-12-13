<?php

declare(strict_types=1);

namespace App\Seo;

use App\Search\ReadModel\GuideView;
use App\Seo\ValueObject\PageMeta;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The meta of a guide (#80), as LandingPageMeta: the staff title when set, else `guide.title`
 * with the h1 through TitleChain (≤ 60); the staff meta description, else `guide.description`
 * built from the h1. Always indexable, canonical its own absolute URL, `og:type` article.
 */
final class GuideMeta
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urls,
        private readonly TitleChain $titles,
        #[Autowire('%site.name%')]
        private readonly string $site,
    ) {
    }

    public function for(GuideView $guide): PageMeta
    {
        $parameters = ['name' => $guide->h1];
        $title = null !== $guide->title && '' !== trim($guide->title)
            ? trim($guide->title)
            : $this->titles->fit([['guide.title', $parameters]], $guide->h1);
        $description = null !== $guide->metaDescription && '' !== trim($guide->metaDescription)
            ? $guide->metaDescription
            : $this->translator->trans('guide.description', $parameters + ['site' => $this->site], 'seo');

        return new PageMeta(
            $title,
            MetaDescription::fit($description),
            $this->urls->generate('guide', ['slug' => $guide->slug], UrlGeneratorInterface::ABSOLUTE_URL),
            false,
            'article',
        );
    }
}
