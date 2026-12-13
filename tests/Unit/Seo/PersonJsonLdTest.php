<?php

declare(strict_types=1);

namespace App\Tests\Unit\Seo;

use App\Search\ReadModel\AuthorView;
use App\Seo\PersonJsonLd;
use PHPUnit\Framework\TestCase;

final class PersonJsonLdTest extends TestCase
{
    private const string HOME = 'https://example.ch/';
    private const string URL = 'https://example.ch/ratgeber/autor/toni';

    public function test_a_profile_page_holds_the_person_with_every_field(): void
    {
        $author = new AuthorView('toni', 'Toni Muster', 'Redaktion', 'Schreibt gern.', 'https://example.org/toni', null, new \DateTimeImmutable('2026-06-16 09:30:00+00:00'));

        $data = PersonJsonLd::build($author, self::URL, self::HOME, 'https://example.ch/media/authors/x-640.jpg');

        self::assertSame([
            '@context' => 'https://schema.org',
            '@type' => 'ProfilePage',
            'url' => self::URL,
            'mainEntity' => [
                '@type' => 'Person',
                '@id' => self::URL.'#person',
                'name' => 'Toni Muster',
                'jobTitle' => 'Redaktion',
                'image' => 'https://example.ch/media/authors/x-640.jpg',
                'url' => self::URL,
                'sameAs' => ['https://example.org/toni'],
                'worksFor' => ['@id' => self::HOME.'#organization'],
            ],
        ], $data);
    }

    public function test_a_person_without_role_photo_or_link_leaves_them_out(): void
    {
        $author = new AuthorView('anna', 'Anna', null, null, null, null, new \DateTimeImmutable('2026-06-16 09:30:00+00:00'));

        $person = PersonJsonLd::build($author, self::URL, self::HOME, null)['mainEntity'];

        self::assertIsArray($person);
        self::assertSame(['@type', '@id', 'name', 'url', 'worksFor'], array_keys($person));
    }
}
