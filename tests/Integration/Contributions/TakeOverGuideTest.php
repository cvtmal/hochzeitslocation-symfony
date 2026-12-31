<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Cms\Command\DeleteGuide;
use App\Contributions\Command\SubmitQuestionnaire;
use App\Contributions\Command\TakeOverGuide;
use App\Contributions\Exception\TakeOverRefused;
use App\Contributions\ReadModel\SubmissionQuery;
use App\Contributions\ValueObject\InvitationKind;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\TopicFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * A sent Hochzeitstipp becomes the draft of a guide (#108, R-107). The author is tested with the expert report.
 */
final class TakeOverGuideTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;

    private const array QUESTIONS = ['Was kostet eine Torte?', 'Wann bestellen?', 'Wie viele Stücke?'];

    public function test_the_answers_become_an_unpublished_guide_along_the_questions(): void
    {
        $id = $this->sent([
            'writing' => 'questions',
            'question_1' => "Ab 8 Franken.\r\nPro Stück.",
            'question_3' => 'Eines pro Gast.',
            'free_text' => 'Der andere Text',
            'title_proposal' => 'Die Torte zur Hochzeit',
            'tip_2' => 'Früh probieren',
            'tip_5' => 'Kühl stellen',
            'couple_question_1' => 'Geht das vegan?',
            'couple_answer_1' => 'Ja.',
            'couple_question_2' => 'Ohne Antwort',
            'couple_answer_3' => 'Ohne Frage',
            'links' => ['https://example.ch/fotos', 'https://youtu.be/dQw4w9WgXcQ', 'https://vimeo.com/76979871'],
        ]);

        self::assertFalse($this->dispatch(new TakeOverGuide($id)));

        $guide = $this->only('SELECT id, slug, h1, title, intro, body, faq, video_url, author_id, published_on FROM guides');
        $guideId = array_shift($guide);
        self::assertIsString($guide['faq']);
        $guide['faq'] = json_decode($guide['faq'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([
            'slug' => 'die-torte-zur-hochzeit',
            'h1' => 'Die Torte zur Hochzeit',
            'title' => null,
            'intro' => null,
            'body' => "## Was kostet eine Torte?\n\nAb 8 Franken.\nPro Stück.\n\n## Wie viele Stücke?\n\nEines pro Gast.\n\n## Kurze Tipps\n\n- Früh probieren\n- Kühl stellen",
            'faq' => [['answer' => 'Ja.', 'question' => 'Geht das vegan?']],
            'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'author_id' => $this->only("SELECT id FROM authors WHERE slug = 'anna-muster'")['id'],
            'published_on' => null,
        ], $guide);
        self::assertSame($guideId, new SubmissionQuery($this->connection)->byInvitation($id)?->guideId);
    }

    /**
     * @param array<string, mixed> $answers
     */
    #[DataProvider('texts')]
    public function test_the_text_is_the_chosen_one_or_the_only_one(array $answers, string $body): void
    {
        $this->dispatch(new TakeOverGuide($this->sent($answers)));

        self::assertSame(['body' => $body], $this->only('SELECT body FROM guides'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function texts(): iterable
    {
        $question = ['question_2' => 'Ein Jahr vorher.'];
        $free = ['free_text' => " Mein Text.\r\n\r\n## Mein Titel "];
        $asQuestion = "## Wann bestellen?\n\nEin Jahr vorher.";
        $asFree = "Mein Text.\n\n## Mein Titel";

        yield 'free' => [['writing' => 'free', ...$question, ...$free], $asFree];
        yield 'free, but only questions answered' => [['writing' => 'free', ...$question], $asQuestion];
        yield 'questions, but only the free text written' => [['writing' => 'questions', ...$free], $asFree];
        yield 'a topic without questions' => [['questions' => [], ...$free], $asFree];
        yield 'only a tip' => [['writing' => 'questions', 'tip_1' => 'Früh probieren'], "## Kurze Tipps\n\n- Früh probieren"];
        yield 'nothing written' => [['writing' => 'questions'], 'Keine Antworten im Fragebogen.'];
    }

    #[DataProvider('titles')]
    public function test_the_title_is_the_proposal_or_the_working_title(string $proposal, string $workingTitle, string $h1, string $slug): void
    {
        $this->dispatch(new TakeOverGuide($this->sent(['title_proposal' => $proposal], $workingTitle)));

        self::assertSame(['h1' => $h1, 'slug' => $slug], $this->only('SELECT h1, slug FROM guides'));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function titles(): iterable
    {
        yield 'no proposal' => ['', 'Torte: Was ein Profi rät', 'Torte: Was ein Profi rät', 'torte-was-ein-profi-raet'];
        yield 'too long for a guide' => ['', str_repeat('ü', 200), str_repeat('ü', 119).'…', str_repeat('ue', 30)];
        yield 'the reserved address' => ['Autor', 'Torte', 'Autor', 'autor-2'];
    }

    public function test_a_long_answer_for_couples_is_shortened(): void
    {
        $this->dispatch(new TakeOverGuide($this->sent(['couple_question_1' => 'Wie lange?', 'couple_answer_1' => str_repeat('ü', 6000)])));

        self::assertSame(['answer' => str_repeat('ü', 4999).'…'], $this->only("SELECT faq->0->>'answer' AS answer FROM guides"));
    }

    public function test_a_second_take_over_is_refused_until_the_guide_is_deleted(): void
    {
        $id = $this->sent();
        $this->dispatch(new TakeOverGuide($id));
        $this->assertRefused('already_taken_over', new TakeOverGuide($id), 1);

        $guide = $this->only('SELECT id, slug FROM guides');
        self::assertIsString($guide['id']);
        self::assertIsString($guide['slug']);
        $this->nextRequest();
        $this->dispatch(new DeleteGuide($guide['id'], $guide['slug']));
        self::assertNull(new SubmissionQuery($this->connection)->byInvitation($id)?->guideId);

        $this->nextRequest();
        $this->dispatch(new TakeOverGuide($id));
        self::assertSame(['slug' => $guide['slug']], $this->only('SELECT slug FROM guides'));
    }

    public function test_an_expert_report_and_answers_that_were_not_sent_are_refused(): void
    {
        $this->assertRefused('not_submitted', new TakeOverGuide($this->begun()));

        $report = InvitationFactory::new()->submitted()->create(['kind' => InvitationKind::ExpertReport]);
        QuestionnaireSubmissionFactory::new()->answers($this->complete(), 7)->submitted()->create(['invitation' => $report]);
        $this->assertRefused('not_submitted', new TakeOverGuide($report->id()));
    }

    public function test_a_text_that_is_too_long_leaves_neither_an_author_nor_a_guide(): void
    {
        $this->assertRefused('invalid', new TakeOverGuide($this->sent(['portrait' => str_repeat('a', 5001)])));
        $this->assertRefused('invalid', new TakeOverGuide($this->sent(['writing' => 'free', 'free_text' => str_repeat('a', 50001)])));
    }

    /**
     * @param array<string, mixed> $answers
     */
    private function sent(array $answers = [], string $workingTitle = 'Torte: Was ein Profi rät'): string
    {
        $id = $this->begun($answers, $workingTitle);
        $this->dispatch(new SubmitQuestionnaire($id));

        return $id;
    }

    /**
     * @param array<string, mixed> $answers
     */
    private function begun(array $answers = [], string $workingTitle = 'Torte: Was ein Profi rät'): string
    {
        $topic = TopicFactory::createOne(['workingTitle' => $workingTitle, 'questions' => self::QUESTIONS]);
        $invitation = InvitationFactory::new()->started()->create(['kind' => InvitationKind::Guide, 'topic' => $topic]);
        QuestionnaireSubmissionFactory::new()
            ->answers([...$this->complete(), 'questions' => self::QUESTIONS, ...$answers], 4)
            ->create(['invitation' => $invitation]);

        return $invitation->id();
    }

    /**
     * @return array<string, mixed>
     */
    private function complete(): array
    {
        return [
            'full_name' => 'Anna Muster',
            'email' => 'anna@example.ch',
            'profession' => 'dj_music',
            'portrait' => 'Ich lege auf.',
            'media_rights' => true,
            'persons_agree' => true,
            'text_exclusivity' => true,
        ];
    }

    /**
     * @param int $drafts how many authors and guides there are, before and after
     */
    private function assertRefused(string $reason, TakeOverGuide $command, int $drafts = 0): void
    {
        try {
            $this->dispatch($command);
            self::fail('The take-over was accepted.');
        } catch (HandlerFailedException $failed) {
            $refused = $failed->getPrevious();
            self::assertInstanceOf(TakeOverRefused::class, $refused);
            self::assertSame($reason, $refused->reason);
        }
        self::assertSame($drafts, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM authors'));
        self::assertSame($drafts, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM guides'));
        self::assertSame($drafts, (int) $this->connection->fetchOne('SELECT COUNT(guide_id) FROM contribution_submissions'));
    }

    /**
     * @return array<string, mixed>
     */
    private function only(string $sql): array
    {
        $rows = $this->connection->fetchAllAssociative($sql);
        self::assertCount(1, $rows);

        return $rows[0];
    }

    /**
     * Staff delete a guide in a request of its own, whose EntityManager does not hold the submission.
     */
    private function nextRequest(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $em->clear();
    }

    private function dispatch(object $command): mixed
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus->dispatch($command)->last(HandledStamp::class)?->getResult();
    }
}
