<?php

declare(strict_types=1);

namespace App\Seo;

use App\Search\ReadModel\GuideView;

/**
 * The Article of a guide (#80, D7). The author is a Person whose `@id` is the one their author
 * page's ProfilePage names; the publisher is the site's Organization, defined once in SiteJsonLd
 * and referenced here by `@id`.
 */
final class ArticleJsonLd
{
    /**
     * @param string $url       the guide's absolute URL
     * @param string $authorUrl the author page's absolute URL
     * @param string $homeUrl   the home page's absolute URL, as SiteJsonLd builds the Organization's `@id`
     *
     * @return array<string, mixed>
     */
    public static function build(GuideView $guide, string $url, string $authorUrl, string $homeUrl): array
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $guide->h1,
        ];
        if (null !== $guide->metaDescription && '' !== trim($guide->metaDescription)) {
            $data['description'] = trim($guide->metaDescription);
        }

        return $data + [
            'datePublished' => $guide->publishedOn->format('Y-m-d'),
            'dateModified' => $guide->updatedAt->format(\DATE_ATOM),
            'mainEntityOfPage' => $url,
            'author' => [
                '@type' => 'Person',
                '@id' => $authorUrl.'#person',
                'name' => $guide->author->name,
                'url' => $authorUrl,
            ],
            'publisher' => ['@id' => $homeUrl.'#organization'],
        ];
    }
}
