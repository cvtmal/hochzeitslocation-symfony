<?php

declare(strict_types=1);

namespace App\Seo;

use App\Search\ReadModel\ExpertReportView;
use App\Search\ReadModel\GuideView;

/**
 * The Article of a guide (#80, D7) or an Erfahrungsbericht (#22). The author is a Person whose `@id` is the one their author
 * page's ProfilePage names; the publisher is the site's Organization, defined once in SiteJsonLd
 * and referenced here by `@id`.
 */
final class ArticleJsonLd
{
    /**
     * @param string      $url       the article's absolute URL
     * @param string      $authorUrl the author page's absolute URL
     * @param string      $homeUrl   the home page's absolute URL, as SiteJsonLd builds the Organization's `@id`
     * @param string|null $imageUrl  the absolute URL of the article's own image
     *
     * @return array<string, mixed>
     */
    public static function build(GuideView|ExpertReportView $article, string $url, string $authorUrl, string $homeUrl, ?string $imageUrl = null): array
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $article->h1,
        ];
        if (null !== $article->metaDescription && '' !== trim($article->metaDescription)) {
            $data['description'] = trim($article->metaDescription);
        }
        if (null !== $imageUrl) {
            $data['image'] = $imageUrl;
        }

        return $data + [
            'datePublished' => $article->publishedOn->format('Y-m-d'),
            'dateModified' => $article->updatedAt->format(\DATE_ATOM),
            'mainEntityOfPage' => $url,
            'author' => [
                '@type' => 'Person',
                '@id' => $authorUrl.'#person',
                'name' => $article->author->name,
                'url' => $authorUrl,
            ],
            'publisher' => ['@id' => $homeUrl.'#organization'],
        ];
    }
}
