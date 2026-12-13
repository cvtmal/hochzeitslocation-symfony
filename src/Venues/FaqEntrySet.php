<?php

declare(strict_types=1);

namespace App\Venues;

use App\Venues\Entity\Venue;
use App\Venues\Entity\VenueFaqEntry;
use App\Venues\Exception\VenueRuleViolation;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Replaces a venue's «Häufige Fragen» as a whole (#83), as PartnerSet does: the rows have no mutator and nothing
 * references their ids, so a change deletes every row and inserts the list at positions 1…n. The deletes are
 * flushed before the inserts are persisted, because Doctrine inserts before it deletes and
 * uk_venue_faq_entries_venue_id_position is not deferrable. The inserts happen at the caller's flush.
 *
 * Texts are trimmed and CRLF becomes LF. The form drops blank rows; an entry left without question or answer, or
 * longer than its column (question 200, answer 1000 characters), is VenueRuleViolation::faqEntryIncomplete() here.
 */
final class FaqEntrySet
{
    /** chk_venue_faq_entries_position. */
    public const int MAX = 20;

    /** The column venue_faq_entries.question. */
    public const int QUESTION_MAX = 200;

    /** The column venue_faq_entries.answer. */
    public const int ANSWER_MAX = 1000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly VenueRows $rows,
    ) {
    }

    /**
     * Answers whether anything changed: the same values in the same order write nothing.
     *
     * @param list<array{question: string, answer: string}> $entries
     *
     * @throws VenueRuleViolation more than MAX entries, or an entry without question or answer, or too long
     */
    public function replace(Venue $venue, array $entries): bool
    {
        if (\count($entries) > self::MAX) {
            throw VenueRuleViolation::tooManyFaqEntries();
        }
        $wanted = array_map(self::normalise(...), $entries);

        $current = $this->rows->faqEntries($venue);
        $stored = array_map(static fn (VenueFaqEntry $entry): array => [
            'question' => $entry->question(),
            'answer' => $entry->answer(),
        ], $current);
        if ($stored === $wanted) {
            return false;
        }

        foreach ($current as $entry) {
            $this->em->remove($entry);
        }
        $this->em->flush();

        foreach ($wanted as $index => $entry) {
            $this->em->persist(new VenueFaqEntry($venue, $index + 1, $entry['question'], $entry['answer']));
        }

        return true;
    }

    /**
     * @param array{question: string, answer: string} $entry
     *
     * @return array{question: string, answer: string}
     */
    private static function normalise(array $entry): array
    {
        $question = trim(str_replace("\r\n", "\n", $entry['question']));
        $answer = trim(str_replace("\r\n", "\n", $entry['answer']));
        if ('' === $question || '' === $answer
            || mb_strlen($question) > self::QUESTION_MAX || mb_strlen($answer) > self::ANSWER_MAX) {
            throw VenueRuleViolation::faqEntryIncomplete();
        }

        return ['question' => $question, 'answer' => $answer];
    }
}
