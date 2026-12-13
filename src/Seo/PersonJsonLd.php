<?php

declare(strict_types=1);

namespace App\Seo;

use App\Search\ReadModel\AuthorView;

/**
 * An author's page (#80, D7, R-39): a ProfilePage whose main entity is the author as a Person,
 * working for the site's Organization (SiteJsonLd's `@id`). The Person's `@id` is the one a
 * guide's Article names as its author.
 */
final class PersonJsonLd
{
    /**
     * @param string      $url      the author page's absolute URL
     * @param string      $homeUrl  the home page's absolute URL
     * @param string|null $imageUrl the photo's absolute URL, null without a photo
     *
     * @return array<string, mixed>
     */
    public static function build(AuthorView $author, string $url, string $homeUrl, ?string $imageUrl): array
    {
        $person = [
            '@type' => 'Person',
            '@id' => $url.'#person',
            'name' => $author->name,
        ];
        if (null !== $author->role && '' !== trim($author->role)) {
            $person['jobTitle'] = trim($author->role);
        }
        if (null !== $imageUrl) {
            $person['image'] = $imageUrl;
        }
        $person['url'] = $url;
        if (null !== $author->linkUrl && '' !== trim($author->linkUrl)) {
            $person['sameAs'] = [trim($author->linkUrl)];
        }
        $person['worksFor'] = ['@id' => $homeUrl.'#organization'];

        return [
            '@context' => 'https://schema.org',
            '@type' => 'ProfilePage',
            'url' => $url,
            'mainEntity' => $person,
        ];
    }
}
