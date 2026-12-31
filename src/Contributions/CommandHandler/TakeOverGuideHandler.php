<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Cms\Command\SaveGuide;
use App\Cms\Repository\GuideRepository;
use App\Contributions\Command\TakeOverGuide;
use App\Contributions\DraftParts;
use App\Contributions\Exception\TakeOverRefused;
use App\Contributions\Questionnaire\AnswersAsMarkdown;
use App\Contributions\Questionnaire\Field;
use App\Contributions\Questionnaire\GuideQuestionnaire;
use App\Contributions\Questionnaire\Step;
use App\Contributions\Repository\InvitationRepository;
use App\Contributions\Repository\SubmissionRepository;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\WritingMode;
use App\Shared\Messenger\CommandHandlerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Makes the draft with the commands of `Cms`, inside this handler's transaction: when one of them refuses, neither
 * an author nor a guide is left. Nothing is published. A title or an answer that is too long for the guide is
 * shortened, because nobody can change a sent answer; the whole text stays readable at the invitation.
 */
final class TakeOverGuideHandler implements CommandHandlerInterface
{
    /** The address of the author pages, which SaveGuide refuses. */
    private const string RESERVED_SLUG = 'autor';
    private const int MAX_H1 = 120;
    private const int MAX_FAQ_ANSWER = 5000;
    /** How many tips, and how many questions of couples, the questionnaire asks for. */
    private const int EXTRAS = 5;

    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly SubmissionRepository $submissions,
        private readonly GuideRepository $guides,
        private readonly GuideQuestionnaire $questionnaire,
        private readonly AnswersAsMarkdown $markdown,
        private readonly DraftParts $parts,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @return bool whether an uploaded author photo was left out because it could not be processed
     *
     * @throws TakeOverRefused
     */
    public function __invoke(TakeOverGuide $command): bool
    {
        $id = $command->invitationId;
        $invitation = $this->invitations->lock($id);
        $submission = $this->submissions->ofLockedInvitation($id);
        if (InvitationKind::Guide !== $invitation->kind() || null === $submission?->submittedAt()) {
            throw TakeOverRefused::notSubmitted($id);
        }
        if (null !== $submission->guide()) {
            throw TakeOverRefused::alreadyTakenOver($id);
        }

        $answers = $submission->answers();
        $title = DraftParts::text($answers, 'title_proposal');
        if ('' === $title) {
            $title = $invitation->topic()?->workingTitle() ?? '';
        }
        $author = $this->parts->author($id, $command->authorId, $answers);
        $body = implode("\n\n", array_filter([$this->post($answers), $this->tips($answers)], static fn (string $part): bool => '' !== $part));

        $guideId = $this->parts->dispatch($id, new SaveGuide(
            id: null,
            slug: DraftParts::freeSlug($title, 'hochzeitstipp', fn (string $slug): bool => self::RESERVED_SLUG === $slug || null !== $this->guides->findOneBySlug($slug)),
            title: null,
            metaDescription: null,
            h1: self::shortened($title, self::MAX_H1),
            intro: null,
            body: '' === $body ? $this->translator->trans('take_over.empty_body', [], 'contributions') : $body,
            criteria: [],
            listHeading: null,
            faq: self::faq($answers),
            authorId: $author['id'],
            publishedOn: null,
            videoUrl: DraftParts::firstVideo($answers['links'] ?? null),
        ));
        $submission->takeOverGuide($this->guides->find($guideId) ?? throw new \LogicException('The new guide is missing.'));

        return $author['photoLeftOut'];
    }

    /**
     * The text of the chosen way to write. When that one is empty, the other one: both are asked, and a topic
     * without questions offers no choice.
     *
     * @param array<string, mixed> $answers
     */
    private function post(array $answers): string
    {
        $post = $this->questionnaire->steps($answers)[1];
        $questions = array_values(array_filter($post->fields, static fn (Field $field): bool => str_starts_with($field->code, 'question_')));
        $alongTheQuestions = $this->markdown->of([new Step($post->title, $post->intro, $questions)], $answers);
        $free = str_replace("\r\n", "\n", DraftParts::text($answers, 'free_text'));

        return WritingMode::Free->value === ($answers['writing'] ?? null)
            ? ('' === $free ? $alongTheQuestions : $free)
            : ('' === $alongTheQuestions ? $free : $alongTheQuestions);
    }

    /**
     * @param array<string, mixed> $answers
     */
    private function tips(array $answers): string
    {
        $tips = [];
        for ($number = 1; $number <= self::EXTRAS; ++$number) {
            $tip = DraftParts::text($answers, 'tip_'.$number);
            if ('' !== $tip) {
                $tips[] = '- '.$tip;
            }
        }

        return [] === $tips ? '' : \sprintf("## %s\n\n%s", $this->translator->trans('take_over.tips', [], 'contributions'), implode("\n", $tips));
    }

    /**
     * Only whole pairs: an FAQ entry needs its question and its answer.
     *
     * @param array<string, mixed> $answers
     *
     * @return list<array{question: string, answer: string}>
     */
    private static function faq(array $answers): array
    {
        $faq = [];
        for ($number = 1; $number <= self::EXTRAS; ++$number) {
            $question = DraftParts::text($answers, 'couple_question_'.$number);
            $answer = DraftParts::text($answers, 'couple_answer_'.$number);
            if ('' !== $question && '' !== $answer) {
                $faq[] = ['question' => $question, 'answer' => self::shortened($answer, self::MAX_FAQ_ANSWER)];
            }
        }

        return $faq;
    }

    private static function shortened(string $text, int $max): string
    {
        return mb_strlen($text) <= $max ? $text : rtrim(mb_substr($text, 0, $max - 1)).'…';
    }
}
