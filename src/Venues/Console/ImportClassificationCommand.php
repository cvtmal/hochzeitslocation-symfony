<?php

declare(strict_types=1);

namespace App\Venues\Console;

use App\Venues\ClassificationSheet;
use App\Venues\Command\ChangeVenueTerms;
use App\Venues\Exception\StaleEdit;
use App\Venues\Exception\VenueNotFound;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\ReadModel\VenueClassificationQuery;
use App\Venues\ReadModel\VenueClassificationState;
use App\Venues\ReadModel\VenueDetailQuery;
use App\Venues\ValueObject\ClassificationRow;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Sets Haupt-Art, weitere Arten, Lage and Stil of every venue from the owner's «Location-Zuordnung»
 * sheet saved as CSV (#68, R-37), through `ChangeVenueTerms` (audited as `console`, one dispatch and
 * one transaction per venue). Repeatable: a row whose venue already has these values is not
 * dispatched, so a second run changes nothing and writes no audit row.
 *
 * - A row matches by column B (current or history slug), else by the slug of column O
 *   (`/location/<slug>`); B and O naming two venues is a conflict, a venue named by an earlier row a
 *   duplicate. Neither is guessed further (no case folding, no URL decoding).
 * - E and F replace the Haupt-Art and the whole `kind` group (an empty F clears the weitere Arten).
 *   A non-empty G replaces `setting` (its first value is the main setting), a non-empty H replaces
 *   `style`; an empty G or H leaves that group alone. `lake` stays on a venue in a lake region (the
 *   rule of `VenueRegionSet`). The other five filter groups and Apéro-Location are passed unchanged.
 * - A row with a problem (unknown value, no Haupt-Art …) is not applied at all. A refusal of the
 *   handler is listed and the run goes on. Only an unreadable file or a sheet without its columns
 *   exits non-zero.
 * - A changed venue gets `cms_edited_at`, so the folder import skips it from then on. Its purge
 *   empties this process's cache store only; on the server purge after the run.
 */
#[AsCommand(name: 'app:venues:import-classification', description: 'Set Haupt-Art, weitere Arten, Lage and Stil from the «Location-Zuordnung» sheet')]
final class ImportClassificationCommand
{
    private const string LOCALE = 'de';

    public function __construct(
        private readonly MessageBusInterface $commandBus,
        private readonly VenueDetailQuery $slugs,
        private readonly VenueClassificationQuery $venues,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The «Location-Zuordnung» sheet, a CSV file')]
        string $file,
        #[Option('Say what would change, write nothing')]
        bool $dryRun = false,
    ): int {
        try {
            $sheet = ClassificationSheet::read($file);
        } catch (\RuntimeException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $counts = ['changed' => 0, 'unchanged' => 0];
        $lists = ['unmatched' => [], 'invalid' => [], 'conflict' => [], 'duplicate' => [], 'refused' => [], 'no town' => [], 'lake' => []];
        /** @var array<int, int> $matchedBy venue number → sheet row */
        $matchedBy = [];

        foreach ($sheet->rows() as $row) {
            if ($row->hasProblems() || null === $row->mainKind) {
                $lists['invalid'][] = \sprintf('row %d: %s', $row->line, implode('; ', $row->problems));
                continue;
            }

            $bySlug = '' === $row->slug ? null : $this->slugs->resolveSlug($row->slug, self::LOCALE);
            $byUrl = null === $row->newUrlSlug ? null : $this->slugs->resolveSlug($row->newUrlSlug, self::LOCALE);
            if (null !== $bySlug && null !== $byUrl && $bySlug->number !== $byUrl->number) {
                $lists['conflict'][] = \sprintf('row %d: slug \'%s\' is #%d, new URL \'%s\' is #%d', $row->line, $row->slug, $bySlug->number, $row->newUrlSlug, $byUrl->number);
                continue;
            }
            $number = ($bySlug ?? $byUrl)?->number;
            $state = null === $number ? null : $this->venues->forNumber($number);
            if (null === $state) {
                $lists['unmatched'][] = \sprintf('row %d: slug \'%s\', new URL %s', $row->line, $row->slug, null === $row->newUrlSlug ? 'none' : "'".$row->newUrlSlug."'");
                continue;
            }
            if (isset($matchedBy[$state->number])) {
                $lists['duplicate'][] = \sprintf('row %d: #%d %s, already set by row %d', $row->line, $state->number, $state->slug, $matchedBy[$state->number]);
                continue;
            }
            $matchedBy[$state->number] = $row->line;

            if (!$state->hasTown) {
                $lists['no town'][] = \sprintf('row %d: #%d %s (Region alt: %s)', $row->line, $state->number, $state->slug, '' === $row->regionOld ? '-' : $row->regionOld);
            }
            if (\in_array('lake', $row->settings, true) && !$state->inLakeRegion) {
                $lists['lake'][] = \sprintf('row %d: #%d %s', $row->line, $state->number, $state->slug);
            }

            $command = self::command($row, $row->mainKind, $state);
            if (null === $command) {
                ++$counts['unchanged'];
            } elseif ($dryRun) {
                ++$counts['changed'];
            } else {
                $refusal = $this->apply($command);
                if (null === $refusal) {
                    ++$counts['changed'];
                } else {
                    $lists['refused'][] = \sprintf('row %d: #%d %s: %s', $row->line, $state->number, $state->slug, $refusal);
                }
            }
        }

        $io->writeln(\sprintf(
            '%sRows: %d. Changed: %d, unchanged: %d, unmatched: %d, invalid: %d, conflict: %d, duplicate: %d, refused: %d.%s',
            $dryRun ? 'Dry run: ' : '',
            \count($sheet->rows()),
            $counts['changed'],
            $counts['unchanged'],
            \count($lists['unmatched']),
            \count($lists['invalid']),
            \count($lists['conflict']),
            \count($lists['duplicate']),
            \count($lists['refused']),
            null === $sheet->blankLine() ? '' : \sprintf(' Ignored after row %d: %d.', $sheet->blankLine(), $sheet->ignoredAfterBlank()),
        ));
        $headings = [
            'unmatched' => 'Unmatched',
            'invalid' => 'Invalid, not applied',
            'conflict' => 'Conflict (slug and new URL name two venues), not applied',
            'duplicate' => 'Duplicate (venue already set by an earlier row), not applied',
            'refused' => 'Refused',
            'no town' => 'No town (canton and town: app:venues:report-place-gaps)',
            'lake' => 'Am See without a lake region',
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
     * The command that gives the venue the row's values, null when it has them already (a no-op
     * dispatch would still stamp, purge and audit). `$main` is built as the CMS card builds it:
     * the main setting only; a group without an entry keeps its main term while it stays selected.
     */
    private static function command(ClassificationRow $row, VenueKind $mainKind, VenueClassificationState $state): ?ChangeVenueTerms
    {
        $terms = $state->terms;
        $changed = [];
        if ($mainKind->value !== $state->mainKind) {
            $changed[] = 'mainKind';
        }
        $terms[TermGroup::Kind->value] = $row->kinds;

        $mainSetting = $state->main[TermGroup::Setting->value] ?? null;
        if ([] !== $row->settings) {
            $settings = $row->settings;
            if ($state->inLakeRegion && !\in_array('lake', $settings, true)) {
                $settings[] = 'lake';
            }
            $terms[TermGroup::Setting->value] = $settings;
            if ($row->settings[0] !== $mainSetting) {
                $mainSetting = $row->settings[0];
                $changed[] = 'mainSetting';
            }
        }
        if ([] !== $row->styles) {
            $terms[TermGroup::Style->value] = $row->styles;
        }

        foreach ([TermGroup::Kind, TermGroup::Setting, TermGroup::Style] as $group) {
            $codes = $terms[$group->value] ?? [];
            sort($codes);
            if ($codes !== ($state->terms[$group->value] ?? [])) {
                $changed[] = 'terms.'.$group->value;
            }
        }
        if ([] === $changed) {
            return null;
        }
        sort($changed);

        return new ChangeVenueTerms(
            $state->number,
            $state->loadedAt,
            $changed,
            $terms,
            [TermGroup::Setting->value => $mainSetting],
            $mainKind,
            $state->aperoLocation,
        );
    }

    /**
     * Dispatches the command; answers null, or the message of a refusal (a business rule, a stale
     * token, a venue gone, a code the vocabulary lacks). Anything else is not the row's fault and stops the run.
     */
    private function apply(ChangeVenueTerms $command): ?string
    {
        try {
            $this->commandBus->dispatch($command);
        } catch (HandlerFailedException $failure) {
            foreach ([VenueRuleViolation::class, StaleEdit::class, VenueNotFound::class, \InvalidArgumentException::class] as $class) {
                foreach ($failure->getWrappedExceptions($class) as $refusal) {
                    return $refusal->getMessage();
                }
            }

            throw $failure;
        }

        return null;
    }
}
