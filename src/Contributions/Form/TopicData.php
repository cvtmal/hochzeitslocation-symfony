<?php

declare(strict_types=1);

namespace App\Contributions\Form;

use App\Contributions\Command\CreateTopic;
use App\Contributions\Command\EditTopic;
use App\Contributions\ReadModel\TopicRow;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A topic as its form holds it. The questions are rows with free ones at the end; empty rows fall away on saving, so
 * the form adds and removes a question without a script.
 */
final class TopicData
{
    public const int QUESTIONS_MAX = 20;
    public const int QUESTION_MAX_LENGTH = 200;
    public const int SEARCHES_MAX = 1000000;

    private const int QUESTIONS_MIN_ROWS = 8;
    private const int BLANK_ROWS = 3;

    #[Assert\NotBlank(message: 'contributions.topic.topic', normalizer: 'trim')]
    #[Assert\Length(max: 120, maxMessage: 'contributions.too_long')]
    public ?string $topic = null;

    #[Assert\Length(max: 120, maxMessage: 'contributions.too_long')]
    public ?string $searchTerm = null;

    #[Assert\NotNull(message: 'contributions.topic.searches')]
    #[Assert\Range(notInRangeMessage: 'contributions.topic.searches', min: 0, max: self::SEARCHES_MAX)]
    public ?int $searchesPerMonth = null;

    #[Assert\NotBlank(message: 'contributions.topic.wanted_profession', normalizer: 'trim')]
    #[Assert\Length(max: 120, maxMessage: 'contributions.too_long')]
    public ?string $wantedProfession = null;

    #[Assert\NotBlank(message: 'contributions.topic.working_title', normalizer: 'trim')]
    #[Assert\Length(max: 200, maxMessage: 'contributions.too_long')]
    public ?string $workingTitle = null;

    /** @var array<int, string|null> */
    #[Assert\All([new Assert\Length(max: self::QUESTION_MAX_LENGTH, maxMessage: 'contributions.too_long')])]
    public array $questions = [];

    public static function forNew(): self
    {
        $data = new self();
        $data->questions = self::padded([]);

        return $data;
    }

    public static function fromRow(TopicRow $row): self
    {
        $data = new self();
        $data->topic = $row->topic;
        $data->searchTerm = $row->searchTerm;
        $data->searchesPerMonth = $row->searchesPerMonth;
        $data->wantedProfession = $row->wantedProfession;
        $data->workingTitle = $row->workingTitle;
        $data->questions = self::padded($row->questions);

        return $data;
    }

    /**
     * The questions without empty rows, after the move of a pressed button: `up-<row>`, `down-<row>` or
     * `remove-<row>`. The number is that of the posted row, so an emptied row above does not shift the press.
     * Not named `questions()`: the form would read that method instead of the property, and lose the free rows.
     *
     * @return list<string>
     */
    public function filledQuestions(string $move = ''): array
    {
        $questions = array_filter($this->questions, static fn (?string $question): bool => '' !== trim($question ?? ''));
        $rows = array_keys($questions);
        $questions = array_values($questions);

        $at = 1 === preg_match('/^(up|down|remove)-(\d{1,3})$/D', $move, $press) ? array_search((int) $press[2], $rows, true) : false;
        if (false === $at) {
            return $questions;
        }
        if ('remove' === $press[1]) {
            array_splice($questions, $at, 1);

            return $questions;
        }

        $other = 'up' === $press[1] ? $at - 1 : $at + 1;
        if (isset($questions[$other])) {
            [$questions[$at], $questions[$other]] = [$questions[$other], $questions[$at]];
        }

        return array_values($questions);
    }

    public function toCreate(string $id): CreateTopic
    {
        return new CreateTopic($id, (string) $this->topic, $this->searchTerm, (int) $this->searchesPerMonth, (string) $this->wantedProfession, (string) $this->workingTitle, $this->filledQuestions());
    }

    public function toEdit(string $id, string $move): EditTopic
    {
        return new EditTopic($id, (string) $this->topic, $this->searchTerm, (int) $this->searchesPerMonth, (string) $this->wantedProfession, (string) $this->workingTitle, $this->filledQuestions($move));
    }

    /**
     * Whether saving would change nothing.
     */
    public static function matches(EditTopic $command, TopicRow $row): bool
    {
        return $command->topic === $row->topic
            && $command->searchTerm === $row->searchTerm
            && $command->searchesPerMonth === $row->searchesPerMonth
            && $command->wantedProfession === $row->wantedProfession
            && $command->workingTitle === $row->workingTitle
            && $command->questions === $row->questions;
    }

    /**
     * @param list<string> $questions
     *
     * @return list<string|null>
     */
    private static function padded(array $questions): array
    {
        $rows = min(self::QUESTIONS_MAX, max(self::QUESTIONS_MIN_ROWS, \count($questions) + self::BLANK_ROWS));

        return array_pad($questions, $rows, null);
    }
}
