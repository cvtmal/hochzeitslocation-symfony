<?php

declare(strict_types=1);

namespace App\Stats;

use App\Shared\Extension\SalesFiguresSource;
use App\Stats\ReadModel\PublishedVenuesQuery;
use App\Stats\ReadModel\SiteStatsQuery;
use App\Stats\ReadModel\SiteSummary;
use App\Stats\ValueObject\StatsPeriod;
use Psr\Clock\ClockInterface;
use Symfony\Component\String\UnicodeString;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The loop of the sales board on Flipnote: an overview, a detail screen per figure in the overview's
 * colour, and a joke in between. A screen has seven rows of 22 tiles. A tile shows a printable ASCII
 * character or one of eight colours, so German text is spelled out (ae, oe, ue). Every row has the
 * full width, because Flipnote centres a shorter one. The board is readable by anyone with its link.
 */
final class SalesBoard
{
    /** The texts `board.joke.1` to `board.joke.<JOKES>`; a night shows three of them. */
    public const int JOKES = 12;

    private const int WIDTH = 22;
    private const int INNER = self::WIDTH - 2;
    private const int TOP = 5;

    private const string LISTINGS = '🟦';
    private const string CLICKS = '🟨';
    private const string INQUIRIES = '🟧';
    private const string REVENUE = '🟩';
    private const array CONFETTI = ['🟥', '🟧', '🟨', '🟩', '🟦', '🟪'];

    public function __construct(
        private readonly PublishedVenuesQuery $venues,
        private readonly SiteStatsQuery $stats,
        private readonly SalesFiguresSource $sales,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return list<list<string>>
     */
    public function screens(): array
    {
        $today = $this->clock->now()->setTimezone(new \DateTimeZone('Europe/Zurich'))->setTime(0, 0);
        $yesterday = $today->modify('-1 day');
        $monthAgo = StatsPeriod::Days30->firstDay($today);

        $venues = $this->venues->newSince($monthAgo);
        $sales = $this->sales->figures($today);
        $year = $this->stats->summary(StatsPeriod::Days365->firstDay($today), $today);
        $periods = [
            'board.yesterday' => $this->stats->summary($yesterday, $yesterday),
            'board.days_7' => $this->stats->summary(StatsPeriod::Days7->firstDay($today), $today),
            'board.days_30' => $this->stats->summary($monthAgo, $today),
            'board.days_365' => $year,
        ];
        $firstJoke = 3 * (int) $today->format('z');

        $screens = [
            [
                self::centre($this->text('board.title')),
                self::blank(),
                self::row($this->text('board.listings'), self::number($venues->total()), self::LISTINGS),
                self::row($this->text('board.clicks'), self::number($year->detailViews), self::CLICKS),
                self::row($this->text('board.inquiries'), self::number($year->inquiries), self::INQUIRIES),
                self::row($today->format('Y'), self::francs($sales->wonThisYear), self::REVENUE),
                self::blank(),
            ],
            $this->joke($firstJoke),
            $this->detail('board.listings', self::LISTINGS, [
                self::row($this->text('board.premium'), self::number($venues->premium)),
                self::row($this->text('board.standard'), self::number($venues->standard)),
                self::row($this->text('board.granted'), self::number($venues->granted)),
                self::row($this->text('board.free'), self::number($venues->free)),
                self::row($this->text('board.new'), self::number($venues->new)),
            ]),
            $this->detail('board.clicks', self::CLICKS, $this->periodRows($periods, static fn (SiteSummary $s): int => $s->detailViews)),
        ];

        $top = $this->topRows($monthAgo, $today);
        if ([] !== $top) {
            $screens[] = $this->detail('board.top', self::CLICKS, $top);
        }

        return [
            ...$screens,
            $this->joke($firstJoke + 1),
            $this->detail('board.inquiries', self::INQUIRIES, $this->periodRows($periods, static fn (SiteSummary $s): int => $s->inquiries)),
            $this->detail('board.revenue', self::REVENUE, [
                self::row($today->format('Y'), self::francs($sales->wonThisYear)),
                // Noon, so the month is right whatever timezone the message formatter uses.
                self::row($this->text('board.month', ['date' => $today->setTime(12, 0)]), self::francs($sales->wonThisMonth)),
                self::row($this->text('board.open'), self::francs($sales->open)),
                self::row($this->text('board.deals', ['year' => $today->format('Y')]), self::number($sales->dealsWonThisYear)),
            ]),
            $this->joke($firstJoke + 2),
        ];
    }

    /**
     * The title in a bar of the figure's colour, then up to five rows.
     *
     * @param list<string> $rows
     *
     * @return list<string>
     */
    private function detail(string $title, string $tile, array $rows): array
    {
        $text = $this->text($title);
        $bar = str_repeat($tile, max(0, intdiv(self::WIDTH - \strlen($text) - 2, 2)));
        $head = $bar.str_pad($text, self::WIDTH - 2 * mb_strlen($bar), ' ', \STR_PAD_BOTH).$bar;

        return array_pad([$head, self::blank(), ...$rows], 7, self::blank());
    }

    /**
     * Up to five lines between two rows of confetti.
     *
     * @return list<string>
     */
    private function joke(int $index): array
    {
        $lines = array_map(self::centre(...), explode("\n", $this->text('board.joke.'.($index % self::JOKES + 1))));
        $lines = [...array_fill(0, max(0, intdiv(5 - \count($lines), 2)), self::blank()), ...$lines];

        return [self::confetti(0), ...array_pad($lines, 5, self::blank()), self::confetti(3)];
    }

    /**
     * @param array<string, SiteSummary> $periods
     * @param \Closure(SiteSummary): int $figure
     *
     * @return list<string>
     */
    private function periodRows(array $periods, \Closure $figure): array
    {
        $rows = [];
        foreach ($periods as $label => $summary) {
            $rows[] = self::row($this->text($label), self::number($figure($summary)));
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function topRows(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $rows = [];
        foreach (\array_slice($this->stats->venues($from, $to), 0, self::TOP) as $index => $venue) {
            if ($venue->detailViews > 0) {
                $rows[] = self::row(($index + 1).' '.self::ascii($venue->name), self::number($venue->detailViews));
            }
        }

        return $rows;
    }

    /**
     * An optional colour tile, the label left, the figure right; a long label is cut so the figure always fits.
     */
    private static function row(string $label, string $figure, string $tile = ''): string
    {
        $lead = '' === $tile ? '' : $tile.' ';
        $room = self::INNER - mb_strlen($lead) - \strlen($figure) - 1;

        return ' '.$lead.str_pad(rtrim(substr($label, 0, $room)), $room).' '.$figure.' ';
    }

    private static function centre(string $text): string
    {
        return str_pad($text, self::WIDTH, ' ', \STR_PAD_BOTH);
    }

    private static function blank(): string
    {
        return str_repeat(' ', self::WIDTH);
    }

    private static function confetti(int $offset): string
    {
        $row = '';
        for ($tile = 0; $tile < self::WIDTH; ++$tile) {
            $row .= self::CONFETTI[($tile + $offset) % \count(self::CONFETTI)];
        }

        return $row;
    }

    private static function number(int $value): string
    {
        return number_format($value, 0, '.', "'");
    }

    private static function francs(int $rappen): string
    {
        return 'CHF '.self::number(intdiv($rappen, 100));
    }

    /**
     * @param array<string, string|\DateTimeImmutable> $parameters
     */
    private function text(string $key, array $parameters = []): string
    {
        return self::ascii($this->translator->trans($key, $parameters, 'stats'));
    }

    /**
     * Keeps line breaks, drops what no tile can show.
     */
    private static function ascii(string $text): string
    {
        $ascii = (new UnicodeString($text))->ascii(['de-ASCII'])->upper()->toString();

        return trim(preg_replace('/[^\n -~]/', '', $ascii) ?? '');
    }
}
