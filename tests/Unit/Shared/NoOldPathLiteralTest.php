<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * #64 moved the venue pages to `/location/{slug}…` and the near-me page to `/in-meiner-naehe`, #66 the full list and
 * its landing pages to `/locations` and `/{slug}`. Every URL comes from the router, so a hand-written old path would be
 * a link that only works through the legacy redirect, or a comment that sends the next reader to a page that moved.
 * This reads the source and fails on any old path outside the redirect controllers. `tests/` is scanned only where it
 * requests real pages (`tests/Load`, the deploy test's stub site); the legacy tests request the old paths on purpose,
 * and so do `tests/Deploy/htaccess-check.sh` and `release-check.sh`, which prove the redirects answer.
 */
final class NoOldPathLiteralTest extends TestCase
{
    /**
     * The paths that moved. None holds another: the singular is followed by `/` or `-`, the plural by `s`.
     */
    private const array OLD_PATHS = [
        '/hochzeitslocation/',
        '/hochzeitslocation-in-meiner-naehe',
        '/hochzeitslocations',
    ];

    /** The only files that may name an old path: they answer it with a redirect to the new one. */
    private const array ALLOWED = [
        'src/Inquiries/Controller/LegacyInquiryPathController.php',
        'src/Search/Controller/LegacyListingPathController.php',
        'src/Search/Controller/LegacyNearbyPathController.php',
        'src/Venues/Controller/LegacyVenuePathController.php',
    ];

    /**
     * Directory or file => subdirectories left out, all of them git-ignored output that is rebuilt from the scanned
     * sources: `assets/vendor` (importmap downloads), `public/admin-build` (Vite), `public/assets` (asset-map:compile),
     * `public/bundles` (assets:install) and `public/media` (image variants and documents).
     */
    private const array SCANNED = [
        'src' => [],
        'templates' => [],
        'translations' => [],
        'assets' => ['vendor'],
        'config' => [],
        'public' => ['admin-build', 'assets', 'bundles', 'media'],
        'bin' => [],
        'deploy' => [],
        'admin-ui/src' => [],
        'tests/Load' => [],
        'tests/Deploy/run.sh' => [],
        'Makefile' => [],
        '.github' => [],
    ];

    /**
     * Not URLs: the deploy gate's directory on the server (`bin/deploy-gate`, `deploy/authorized_keys.example`) has
     * the shape of the old venue path. Taken out of a line before it is searched, so a real old path beside it is
     * still found.
     */
    private const array FILESYSTEM_PATHS = [
        '/home/djweddin/deploy/hochzeitslocation/',
    ];

    public function test_no_source_file_names_an_old_path(): void
    {
        $found = array_diff_key(self::occurrences(), array_flip(self::ALLOWED));
        $lines = array_merge(...array_values($found));

        self::assertSame([], $lines, "An old path is written out. Build the URL with the router, or name the new path:\n".implode("\n", $lines));
    }

    /**
     * Proves the scan reads the files, and keeps ALLOWED from outliving a controller.
     */
    public function test_the_allowed_files_are_the_ones_that_keep_an_old_path(): void
    {
        self::assertSame(self::ALLOWED, array_values(array_intersect(self::ALLOWED, array_keys(self::occurrences()))));
    }

    /**
     * @return array<string, non-empty-list<string>> path from the project root => "path:line: literal"
     */
    private static function occurrences(): array
    {
        $root = \dirname(__DIR__, 3);
        $occurrences = [];

        foreach (self::SCANNED as $scanned => $excluded) {
            foreach (self::files($root, $scanned, $excluded) as $path => $contents) {
                // A NUL byte means a font or an image, not text.
                if (str_contains($contents, "\0")) {
                    continue;
                }

                foreach (explode("\n", str_replace(self::FILESYSTEM_PATHS, '', $contents)) as $index => $line) {
                    foreach (self::OLD_PATHS as $literal) {
                        if (str_contains($line, $literal)) {
                            $occurrences[$path][] = \sprintf('%s:%d: %s', $path, $index + 1, $literal);
                        }
                    }
                }
            }
        }

        ksort($occurrences);

        return $occurrences;
    }

    /**
     * @param list<string> $excluded
     *
     * @return iterable<string, string> path from the project root => contents
     */
    private static function files(string $root, string $scanned, array $excluded): iterable
    {
        if (is_file("{$root}/{$scanned}")) {
            yield $scanned => (string) file_get_contents("{$root}/{$scanned}");

            return;
        }

        // Hosting reads public/.htaccess and public/.user.ini, so dot files count.
        foreach ((new Finder())->files()->in("{$root}/{$scanned}")->exclude($excluded)->ignoreDotFiles(false) as $file) {
            yield "{$scanned}/{$file->getRelativePathname()}" => $file->getContents();
        }
    }
}
