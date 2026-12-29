<?php

declare(strict_types=1);

namespace App\Tests\Unit\Seo;

use App\Search\ReadModel\AuthorSummary;
use App\Search\ReadModel\ExpertReportView;
use App\Search\ReadModel\GuideView;
use App\Seo\ArticleJsonLd;
use PHPUnit\Framework\TestCase;

final class ArticleJsonLdTest extends TestCase
{
    private const string HOME = 'https://example.ch/';
    private const string URL = 'https://example.ch/ratgeber/freie-trauung';
    private const string AUTHOR_URL = 'https://example.ch/ratgeber/autor/toni';

    public function test_an_article_names_its_author_and_references_the_organization(): void
    {
        $data = ArticleJsonLd::build(self::guide('Wie eine freie Trauung gelingt.'), self::URL, self::AUTHOR_URL, self::HOME);

        self::assertSame([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => 'Freie Trauung',
            'description' => 'Wie eine freie Trauung gelingt.',
            'datePublished' => '2026-06-15',
            'dateModified' => '2026-06-16T09:30:00+00:00',
            'mainEntityOfPage' => self::URL,
            'author' => [
                '@type' => 'Person',
                '@id' => self::AUTHOR_URL.'#person',
                'name' => 'Toni Muster',
                'url' => self::AUTHOR_URL,
            ],
            'publisher' => ['@id' => self::HOME.'#organization'],
        ], $data);
    }

    public function test_an_article_without_a_meta_description_has_no_description(): void
    {
        self::assertArrayNotHasKey('description', ArticleJsonLd::build(self::guide(null), self::URL, self::AUTHOR_URL, self::HOME));
        self::assertArrayNotHasKey('description', ArticleJsonLd::build(self::guide('  '), self::URL, self::AUTHOR_URL, self::HOME));
    }

    public function test_an_erfahrungsbericht_carries_its_image(): void
    {
        $guide = self::guide(null);
        $report = new ExpertReportView('moschti', null, null, 'Heiraten in der Moschti', null, 'Text.', null, null, 12, $guide->publishedOn, $guide->updatedAt, $guide->author);

        $data = ArticleJsonLd::build($report, 'https://example.ch/profi-empfehlungen/moschti', self::AUTHOR_URL, self::HOME, 'https://example.ch/media/articles/a-1280.jpg');

        self::assertSame('Heiraten in der Moschti', $data['headline']);
        self::assertSame('https://example.ch/media/articles/a-1280.jpg', $data['image']);
        self::assertSame('https://example.ch/profi-empfehlungen/moschti', $data['mainEntityOfPage']);
        self::assertArrayNotHasKey('image', ArticleJsonLd::build($report, self::URL, self::AUTHOR_URL, self::HOME));
    }

    private static function guide(?string $metaDescription): GuideView
    {
        return new GuideView(
            'freie-trauung',
            null,
            $metaDescription,
            'Freie Trauung',
            null,
            '## Ablauf',
            [],
            null,
            [],
            new \DateTimeImmutable('2026-06-15 00:00:00', new \DateTimeZone('Europe/Zurich')),
            new \DateTimeImmutable('2026-06-16 09:30:00+00:00'),
            new AuthorSummary('toni', 'Toni Muster', 'Redaktion', null),
        );
    }
}
