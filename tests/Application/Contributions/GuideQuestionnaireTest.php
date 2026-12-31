<?php

declare(strict_types=1);

namespace App\Tests\Application\Contributions;

use App\Contributions\ValueObject\InvitationKind;
use App\Factory\InvitationFactory;
use App\Factory\TopicFactory;
use App\Tests\Support\Contributions\QuestionnaireFields;
use Doctrine\DBAL\Connection;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

/**
 * The questionnaire of a Hochzeitstipp (#103, R-106): two ways to write, and the copied questions of the topic.
 */
final class GuideQuestionnaireTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;

    private const array QUESTIONS = ['Was kostet es?', 'Wann bestellen?', 'Welche Form?', 'Welche Blumen?', 'Wie lange frisch?', 'Wer bringt ihn?', 'Was passt dazu?', 'Was geht schief?'];

    private KernelBrowser $client;
    private Connection $connection;

    protected function setUp(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $this->client = self::createClient([], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        $this->client->disableReboot();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();

        $pool = self::getContainer()->get('cache.contribution_save');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_step_two_shows_the_topic_and_a_field_per_question(): void
    {
        $this->openStepTwo(self::QUESTIONS);

        self::assertSelectorTextContains('main', 'Schritt 2 von 4 · Dein Beitrag');
        self::assertSelectorTextContains('main dl', 'Musterthema');
        self::assertSelectorTextContains('main dl', 'Musterthema: Was ein Profi rät');
        self::assertSame(self::QUESTIONS, $this->labels());
        self::assertSelectorCount(8, 'main textarea[name^="questionnaire[question_"]');
        self::assertSelectorExists('input[name="questionnaire[writing]"][value="questions"][checked]');
        self::assertSelectorExists('textarea[name="questionnaire[free_text]"]');
    }

    public function test_both_texts_survive_a_switch(): void
    {
        $token = $this->openStepTwo(self::QUESTIONS);
        $six = [];
        for ($number = 1; $number <= 6; ++$number) {
            $six["question_{$number}"] = "Antwort {$number}";
        }

        $this->client->submitForm('Zurück', self::named($six));
        self::assertResponseRedirects("/einladung/{$token}/schritt/1", 303);
        foreach ([['writing' => 'free', 'free_text' => 'Mein eigener Text.'], ['writing' => 'questions']] as $changes) {
            $this->client->request('GET', "/einladung/{$token}/schritt/2");
            $this->client->submitForm('Weiter', self::named($changes));
            self::assertResponseRedirects("/einladung/{$token}/schritt/3", 303);
            self::assertSame($changes['writing'], $this->answers($token)['writing']);
        }

        $expected = [...$six, 'free_text' => 'Mein eigener Text.'];
        self::assertSame($expected, array_intersect_key([...$expected, ...$this->answers($token)], $expected));
        $this->client->request('GET', "/einladung/{$token}/schritt/2");
        foreach ($expected as $code => $text) {
            self::assertSelectorTextSame("#questionnaire_{$code}", $text);
        }
        self::assertSelectorTextSame('#questionnaire_question_7', '');
    }

    public function test_a_later_edit_of_the_topic_moves_no_answer(): void
    {
        $token = $this->openStepTwo(self::QUESTIONS);

        $this->connection->executeStatement("UPDATE contribution_topics SET questions = '[\"Ganz neu?\"]' WHERE topic = 'Musterthema'");
        $this->client->request('GET', "/einladung/{$token}/schritt/2");

        self::assertSame(self::QUESTIONS, $this->labels());
    }

    public function test_a_topic_without_questions_asks_for_the_free_text_only(): void
    {
        $this->openStepTwo([]);

        self::assertSelectorNotExists('[name="questionnaire[writing]"]');
        self::assertSelectorNotExists('[name^="questionnaire[question_"]');
        self::assertSelectorNotExists('.questionnaire__prompts');
        self::assertSelectorExists('textarea[name="questionnaire[free_text]"]');
    }

    public function test_sending_needs_three_confirmations_and_moves_the_topic(): void
    {
        $token = $this->openStepTwo(self::QUESTIONS);
        $this->post($token, 2);
        $this->post($token, 3);
        self::assertResponseRedirects("/einladung/{$token}/schritt/4", 303);

        $this->client->followRedirect();
        $this->client->submitForm('Hochzeitstipp absenden', self::named(['media_rights' => '1', 'text_exclusivity' => '1']));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('#questionnaire_persons_agree_error', 'Bitte bestätige, dass die erkennbaren Personen einverstanden sind.');

        $this->post($token, 4);
        self::assertResponseRedirects("/einladung/{$token}/danke", 303);
        $this->client->followRedirect();
        self::assertSelectorTextSame('h1', 'Danke, Anna, dein Hochzeitstipp ist angekommen');
        self::assertSame(
            ['invitation' => 'submitted', 'topic' => 'submitted'],
            $this->connection->fetchAssociative('SELECT i.state AS invitation, t.state AS topic FROM contribution_invitations i JOIN contribution_topics t ON t.id = i.topic_id WHERE i.token = ?', [$token]),
        );
    }

    public function test_a_question_is_shown_as_typed(): void
    {
        $question = 'Was heisst {x} bei <b>Rosen</b>?';
        $this->openStepTwo([$question]);

        self::assertSame([$question], $this->labels());
        self::assertSelectorTextSame('.questionnaire__prompts li', $question);
    }

    /**
     * @param list<string> $questions
     *
     * @return string the token
     */
    private function openStepTwo(array $questions): string
    {
        $token = InvitationFactory::createOne([
            'kind' => InvitationKind::Guide,
            'topic' => TopicFactory::createOne(['questions' => $questions]),
        ])->token();
        $this->post($token, 1);
        self::assertResponseRedirects("/einladung/{$token}/schritt/2", 303);
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        return $token;
    }

    private function post(string $token, int $step): void
    {
        $this->client->request('POST', "/einladung/{$token}/schritt/{$step}", QuestionnaireFields::guideStep($step));
    }

    /**
     * @return list<string>
     */
    private function labels(): array
    {
        return $this->client->getCrawler()->filter('label[for^="questionnaire_question_"]')->each(static fn ($label): string => $label->text());
    }

    /**
     * @param array<string, string> $values by field code
     *
     * @return array<string, string>
     */
    private static function named(array $values): array
    {
        $named = [];
        foreach ($values as $code => $value) {
            $named["questionnaire[{$code}]"] = $value;
        }

        return $named;
    }

    /**
     * @return array<string, mixed>
     */
    private function answers(string $token): array
    {
        $answers = $this->connection->fetchOne('SELECT s.answers FROM contribution_submissions s JOIN contribution_invitations i ON i.id = s.invitation_id WHERE i.token = ?', [$token]);

        return \is_string($answers) ? json_decode($answers, true, flags: \JSON_THROW_ON_ERROR) : [];
    }
}
