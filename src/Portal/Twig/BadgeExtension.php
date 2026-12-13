<?php

declare(strict_types=1);

namespace App\Portal\Twig;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFunction;

/**
 * `{{ badge_embed_codes(target = null) }}`: the three embed codes of the badge (#84, R-50), for the confirmation on
 * /backlink and for a manager's venue in /konto, so both show the same markup. Each code links `$target`, the
 * home page when null; a path (leading `/`, such as `path('venue_show', …)` in /konto) is joined to the same host.
 * The host comes from `DEFAULT_URI` (the router's `default_uri`), never from the request: the code lands on someone
 * else's site and must name the production host, whatever host the page was served on.
 *
 * The codes are plain strings; the template prints them escaped into a `<textarea readonly>`.
 */
final class BadgeExtension
{
    /** The anchor text and the `alt` of both image links. */
    public const string ANCHOR = 'hochzeitslocation.ch';

    /** Badge file per image key, under `public/badge/`. Stable names: an embed code must never break. */
    private const array IMAGES = [
        'hell' => 'hochzeitslocation-hell.svg',
        'dunkel' => 'hochzeitslocation-dunkel.svg',
    ];

    private readonly string $baseUrl;

    public function __construct(
        #[Autowire(env: 'DEFAULT_URI')]
        string $defaultUri,
    ) {
        $this->baseUrl = rtrim($defaultUri, '/');
    }

    /**
     * @return list<array{key: string, code: string}> keys `hell`, `dunkel`, `text`, in that order
     */
    #[AsTwigFunction('badge_embed_codes')]
    public function badgeEmbedCodes(?string $target = null): array
    {
        $href = self::escape(match (true) {
            null === $target => $this->baseUrl.'/',
            str_starts_with($target, '/') && !str_starts_with($target, '//') => $this->baseUrl.$target,
            default => $target,
        });
        $alt = self::escape(self::ANCHOR);

        $codes = [];
        foreach (self::IMAGES as $key => $file) {
            $src = self::escape($this->baseUrl.'/badge/'.$file);
            $codes[] = [
                'key' => $key,
                'code' => \sprintf('<a href="%s"><img src="%s" alt="%s" width="210" height="56"></a>', $href, $src, $alt),
            ];
        }
        $codes[] = ['key' => 'text', 'code' => \sprintf('<a href="%s">%s</a>', $href, $alt)];

        return $codes;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }
}
