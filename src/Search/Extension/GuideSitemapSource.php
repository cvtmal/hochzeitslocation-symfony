<?php

declare(strict_types=1);

namespace App\Search\Extension;

use App\Search\ReadModel\AuthorQuery;
use App\Search\ReadModel\GuideQuery;
use App\Shared\Extension\SitemapSource;
use App\Shared\ValueObject\SitemapUrl;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Adds the Ratgeber (#80) to `/sitemap-pages.xml`: `/ratgeber` once a guide is published, with the newest guide's
 * `updated_at`; every published guide; every author with a published guide or Erfahrungsbericht (the later of the
 * author's and their newest article's change, since the author page lists them); and `/ueber-uns` without `lastmod`, like
 * `/fuer-locations`. Drafts and guides dated after today stay out. The priority puts them after the partner pages (-20).
 */
#[AsTaggedItem(priority: -30)]
final readonly class GuideSitemapSource implements SitemapSource
{
    public function __construct(
        private UrlGeneratorInterface $urls,
        private GuideQuery $guides,
        private AuthorQuery $authors,
        private ClockInterface $clock,
    ) {
    }

    public function urls(): iterable
    {
        $today = $this->clock->now();
        $guides = $this->guides->sitemap($today);

        if ([] !== $guides) {
            $newest = max(array_column($guides, 'updatedAt'));
            yield new SitemapUrl($this->urls->generate('guides', [], UrlGeneratorInterface::ABSOLUTE_URL), $newest);
        }

        foreach ($guides as $guide) {
            yield new SitemapUrl($this->urls->generate('guide', ['slug' => $guide['slug']], UrlGeneratorInterface::ABSOLUTE_URL), $guide['updatedAt']);
        }

        foreach ($this->authors->sitemap($today) as $author) {
            yield new SitemapUrl($this->urls->generate('guide_author', ['slug' => $author['slug']], UrlGeneratorInterface::ABSOLUTE_URL), $author['updatedAt']);
        }

        yield new SitemapUrl($this->urls->generate('about', [], UrlGeneratorInterface::ABSOLUTE_URL), null);
    }
}
