<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contributions;

use App\Contributions\Form\TopicData;
use App\Contributions\ReadModel\PieceProgress;
use App\Contributions\ReadModel\TopicRow;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\PieceStage;
use App\Contributions\ValueObject\TopicState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The question rows of the topic form (#99): the free ones, and the buttons that move and remove.
 */
final class TopicDataTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int}>
     */
    public static function row_counts(): iterable
    {
        yield 'none' => [0, 8];
        yield 'seven' => [7, 10];
        yield 'eight' => [8, 11];
        yield 'eighteen' => [18, 20];
        yield 'the most' => [20, 20];
    }

    #[DataProvider('row_counts')]
    public function test_free_rows_follow_the_stored_questions(int $stored, int $rows): void
    {
        $questions = array_map(static fn (int $n): string => 'Frage '.$n, range(1, max(1, $stored)));
        $questions = \array_slice($questions, 0, $stored);

        $data = TopicData::fromRow(self::row($questions));

        self::assertCount($rows, $data->questions);
        self::assertSame($questions, $data->filledQuestions());
        self::assertTrue(TopicData::matches($data->toEdit('id', ''), self::row($questions)));
    }

    public function test_a_new_topic_has_eight_free_rows(): void
    {
        self::assertSame(array_fill(0, 8, null), TopicData::forNew()->questions);
        self::assertSame([], TopicData::forNew()->filledQuestions());
    }

    /**
     * @return iterable<string, array{list<string|null>, string, list<string>}>
     */
    public static function presses(): iterable
    {
        yield 'no press drops empty rows' => [['A', null, 'B', '  ', 'C', null], '', ['A', 'B', 'C']];
        yield 'up' => [['A', 'B', 'C'], 'up-2', ['A', 'C', 'B']];
        yield 'down' => [['A', 'B', 'C'], 'down-0', ['B', 'A', 'C']];
        yield 'remove' => [['A', 'B', 'C'], 'remove-1', ['A', 'C']];
        yield 'up on the first' => [['A', 'B'], 'up-0', ['A', 'B']];
        yield 'down on the last' => [['A', 'B'], 'down-1', ['A', 'B']];
        yield 'up across an emptied row' => [['A', null, 'C'], 'up-2', ['C', 'A']];
        yield 'down across an emptied row' => [['A', null, 'C'], 'down-0', ['C', 'A']];
        yield 'remove below an emptied row' => [[null, 'B', 'C'], 'remove-1', ['C']];
        yield 'on an emptied row' => [['A', null, 'C'], 'up-1', ['A', 'C']];
        yield 'unknown row' => [['A', 'B'], 'remove-7', ['A', 'B']];
        yield 'garbage' => [['A', 'B'], 'remove--1', ['A', 'B']];
        yield 'trailing line break' => [['A', 'B'], "remove-1\n", ['A', 'B']];
    }

    /**
     * @param list<string|null> $rows
     * @param list<string>      $expected
     */
    #[DataProvider('presses')]
    public function test_a_press_moves_the_question_of_its_row(array $rows, string $move, array $expected): void
    {
        $data = new TopicData();
        $data->questions = $rows;

        self::assertSame($expected, $data->filledQuestions($move));
    }

    /**
     * @param list<string> $questions
     */
    private static function row(array $questions): TopicRow
    {
        return new TopicRow('id', 'Torte', null, 700, 'Konditorin', 'Die Torte', $questions, TopicState::Open, 0, new PieceProgress(InvitationKind::Guide, PieceStage::Open));
    }
}
