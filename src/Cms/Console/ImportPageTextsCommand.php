<?php

declare(strict_types=1);

namespace App\Cms\Console;

use App\Cms\Command\SaveLandingPage;
use App\Cms\Exception\InvalidLandingPage;
use App\Cms\Exception\LandingPageSlugReserved;
use App\Cms\Exception\LandingPageSlugTaken;
use App\Cms\Exception\LandingPageStale;
use App\Cms\PageTextSheet;
use App\Cms\ReadModel\LandingPageTexts;
use App\Cms\ReadModel\LandingPageTextsQuery;
use App\Cms\ValueObject\PageTextRow;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Writes the texts of Toni's «Toni Texte» sheet saved as CSV (#75, R-36) into the landing pages,
 * through the back office's `SaveLandingPage` (stale token, audited as `console`, one dispatch and
 * one transaction per page, the listings purged after each). Only rows with the status "fertig"
 * are read further; the URL in column E names the page.
 *
 * - A "fertig" row is the page's whole text set: title, meta description, H1, intro, the three
 *   sections and the FAQ replace the page's. An empty cell clears its field, an empty section pair
 *   drops the section, an empty FAQ cell clears the FAQ. An FAQ cell that cannot be split leaves the
 *   page's FAQ as it is; a half section is skipped. Both are listed, the other fields are written.
 *   Name, type, region, criteria, parent, main keyword and indexable pass through unchanged.
 * - The sheet wins over the back office: a page staff edited after an import is overwritten by the
 *   next run of its "fertig" row, because nothing tells a re-run from a later delivery.
 * - Repeatable: a row whose page already holds these texts is not dispatched, so a second run
 *   changes nothing and writes no audit row. An unknown URL and a second row for one page are
 *   listed, never guessed; a refusal of the handler is listed and the run goes on. Only an
 *   unreadable file or another sheet exits non-zero.
 * - Each save purges the listings, the landing pages with them; there is nothing to purge after
 *   the run.
 */
#[AsCommand(name: 'app:cms:import-page-texts', description: 'Write the texts of «Toni Texte» rows with status "fertig" into the landing pages')]
final class ImportPageTextsCommand
{
    public function __construct(
        private readonly MessageBusInterface $commandBus,
        private readonly LandingPageTextsQuery $pages,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The «Toni Texte» sheet, a CSV file')]
        string $file,
        #[Option('Say what would change, write nothing')]
        bool $dryRun = false,
    ): int {
        try {
            $sheet = PageTextSheet::read($file);
        } catch (\RuntimeException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $pages = $this->pages->all();
        $counts = ['changed' => 0, 'unchanged' => 0, 'not fertig' => 0];
        $lists = ['unknown' => [], 'duplicate' => [], 'refused' => [], 'faq' => [], 'section' => []];
        /** @var array<string, int> $handledBy slug → sheet row */
        $handledBy = [];

        foreach ($sheet->rows() as $row) {
            if (!$row->isFertig()) {
                ++$counts['not fertig'];
                continue;
            }
            $slug = $row->slug();
            $page = null === $slug ? null : ($pages[$slug] ?? null);
            if (null === $page) {
                $lists['unknown'][] = \sprintf('row %d: \'%s\'', $row->line, $row->url);
                continue;
            }
            if (isset($handledBy[$page->slug])) {
                $lists['duplicate'][] = \sprintf('row %d: %s, already handled by row %d', $row->line, $page->slug, $handledBy[$page->slug]);
                continue;
            }
            $handledBy[$page->slug] = $row->line;

            if (null === $row->faq) {
                $lists['faq'][] = \sprintf('row %d: %s', $row->line, $page->slug);
            }
            foreach ($row->problems as $problem) {
                if (PageTextSheet::FAQ_NOT_SPLIT === $problem) {
                    continue;
                }
                $lists['section'][] = \sprintf('row %d: %s', $row->line, $problem);
            }

            if (self::holds($page, $row)) {
                ++$counts['unchanged'];
            } elseif ($dryRun) {
                ++$counts['changed'];
            } else {
                $refusal = $this->apply(self::command($page, $row));
                if (null === $refusal) {
                    ++$counts['changed'];
                } else {
                    $lists['refused'][] = \sprintf('row %d: %s: %s', $row->line, $page->slug, $refusal);
                }
            }
        }

        $io->writeln(\sprintf(
            '%sRows: %d. Changed: %d, unchanged: %d, not fertig: %d, unknown URL: %d, duplicate: %d, refused: %d.%s',
            $dryRun ? 'Dry run: ' : '',
            \count($sheet->rows()),
            $counts['changed'],
            $counts['unchanged'],
            $counts['not fertig'],
            \count($lists['unknown']),
            \count($lists['duplicate']),
            \count($lists['refused']),
            null === $sheet->blankLine() ? '' : \sprintf(' Ignored after row %d: %d.', $sheet->blankLine(), $sheet->ignoredAfterBlank()),
        ));
        $headings = [
            'unknown' => 'Unknown URL',
            'duplicate' => 'Duplicate, not applied',
            'refused' => 'Refused',
            'faq' => 'FAQ not split, FAQ left as it was',
            'section' => 'Incomplete section, skipped',
        ];
        foreach ($headings as $key => $heading) {
            if ([] !== $lists[$key]) {
                $io->writeln(\sprintf('%s: %d', $heading, \count($lists[$key])));
                foreach ($lists[$key] as $line) {
                    $io->writeln('  '.$line);
                }
            }
        }

        return Command::SUCCESS;
    }

    /**
     * Whether the page holds the row's texts already, compared as the handler stores them (both
     * sides trimmed, an empty text null); the FAQ only when the cell was split. A no-op dispatch
     * would still move the token, purge and audit.
     */
    private static function holds(LandingPageTexts $page, PageTextRow $row): bool
    {
        return $row->title === $page->title
            && $row->metaDescription === $page->metaDescription
            && $row->h1 === $page->h1
            && $row->intro === $page->intro
            && $row->sections === $page->sections
            && (null === $row->faq || $row->faq === $page->faq);
    }

    private static function command(LandingPageTexts $page, PageTextRow $row): SaveLandingPage
    {
        return new SaveLandingPage(
            id: $page->id,
            slug: $page->slug,
            name: $page->name,
            type: $page->type,
            regionSlug: $page->regionSlug,
            criteria: $page->criteria,
            parentSlug: $page->parentSlug,
            mainKeyword: $page->mainKeyword,
            indexable: $page->indexable,
            title: $row->title,
            metaDescription: $row->metaDescription,
            h1: $row->h1,
            intro: $row->intro,
            sections: $row->sections,
            faq: $row->faq ?? $page->faq,
            loadedAt: $page->loadedAt,
        );
    }

    /**
     * Dispatches the command; answers null, or the message of a refusal (a limit, a stale token,
     * a slug the page can no longer hold). Anything else is not the row's fault and stops the run.
     */
    private function apply(SaveLandingPage $command): ?string
    {
        try {
            $this->commandBus->dispatch($command);
        } catch (HandlerFailedException $failure) {
            foreach ([InvalidLandingPage::class, LandingPageStale::class, LandingPageSlugTaken::class, LandingPageSlugReserved::class] as $class) {
                foreach ($failure->getWrappedExceptions($class) as $refusal) {
                    return $refusal->getMessage();
                }
            }

            throw $failure;
        }

        return null;
    }
}
