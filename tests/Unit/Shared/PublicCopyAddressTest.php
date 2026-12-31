<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

/**
 * Every text for a couple or a manager says "du" and uses Swiss spelling (R-32, #61); `lint:translations` checks ICU
 * syntax only. The match is case-sensitive, so a lower-case third-person "sie" or "ihr" passes. A capitalised
 * third-person "Sie" or "Ihr" (a sentence start) needs its exact fragment in `THIRD_PERSON`. Of the staff catalogues
 * only `cms` `venue.error` is read, because a manager sees those messages in `/konto`.
 */
final class PublicCopyAddressTest extends TestCase
{
    private const array CATALOGUES = ['messages', 'search', 'venues', 'favorites', 'inquiries', 'portal', 'seo', 'shared', 'stats', 'validators', 'styleguide', 'geo', 'media', 'contributions'];

    private const array REFUSED = [
        '/\b(Sie|Ihr|Ihre|Ihrem|Ihren|Ihrer|Ihres|Ihnen)\b/u',
        '/ß/u',
    ];

    /** Domain => dotted key => fragments that are real third person; a fragment its value no longer holds fails. */
    private const array THIRD_PERSON = [
        'seo' => ['error.gone.text' => ['Sie ist bei uns nicht mehr aufgeführt.']],
        'shared' => ['legal.privacy.hosting.errors' => ['Sie enthalten die aufgerufene Seite']],
    ];

    /** Not `templates/admin/crm/email`: staff write those mails. */
    private const array MAIL_TEMPLATE_DIRS = ['templates/emails', 'templates/inquiries/email', 'templates/portal/email', 'templates/contributions/email'];

    public function test_catalogues_for_couples_and_managers_use_du_and_swiss_spelling(): void
    {
        $hits = [];

        foreach (self::CATALOGUES as $domain) {
            $values = self::catalogue($domain);
            if ('validators' === $domain) {
                $values = array_filter(
                    $values,
                    static fn (string $key): bool => !str_starts_with($key, 'cms.') && !str_starts_with($key, 'crm.'),
                    \ARRAY_FILTER_USE_KEY,
                );
            }

            foreach (self::THIRD_PERSON[$domain] ?? [] as $key => $fragments) {
                foreach ($fragments as $fragment) {
                    if (!str_contains($values[$key] ?? '', $fragment)) {
                        $hits[] = "{$domain}:{$key}: stale THIRD_PERSON entry \"{$fragment}\"";
                    }
                }
            }

            foreach ($values as $key => $value) {
                $addressed = str_replace(self::THIRD_PERSON[$domain][$key] ?? [], '', $value);
                if (self::isRefused($addressed)) {
                    $hits[] = "{$domain}:{$key}: {$value}";
                }
            }
        }

        foreach (self::catalogue('cms') as $key => $value) {
            if (str_starts_with($key, 'venue.error.') && self::isRefused($value)) {
                $hits[] = "cms:{$key}: {$value}";
            }
        }

        self::assertSame([], $hits);
    }

    public function test_mail_templates_hold_no_formal_address(): void
    {
        $root = \dirname(__DIR__, 3);
        $hits = [];

        $templates = (new Finder())->files()->name('*.twig')
            ->in(array_map(static fn (string $dir): string => "{$root}/{$dir}", self::MAIL_TEMPLATE_DIRS));
        self::assertGreaterThan(0, $templates->count());

        foreach ($templates as $template) {
            if (self::isRefused($template->getContents())) {
                $hits[] = $template->getRelativePathname();
            }
        }

        self::assertSame([], $hits);
    }

    /**
     * @return array<string, string> dotted key => message
     */
    private static function catalogue(string $domain): array
    {
        return self::flatten((array) Yaml::parseFile(\dirname(__DIR__, 3)."/translations/{$domain}+intl-icu.de.yaml"));
    }

    /**
     * @param array<mixed> $values
     *
     * @return array<string, string>
     */
    private static function flatten(array $values, string $prefix = ''): array
    {
        $flat = [];
        foreach ($values as $key => $value) {
            if (\is_array($value)) {
                $flat += self::flatten($value, "{$prefix}{$key}.");
            } elseif (\is_string($value)) {
                $flat["{$prefix}{$key}"] = $value;
            }
        }

        return $flat;
    }

    private static function isRefused(string $value): bool
    {
        foreach (self::REFUSED as $pattern) {
            if (1 === preg_match($pattern, $value)) {
                return true;
            }
        }

        return false;
    }
}
