<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\Command\DeleteInvitation;
use App\Contributions\Command\SaveStep;
use App\Contributions\Command\SubmitQuestionnaire;
use App\Contributions\Exception\QuestionnaireIncomplete;
use App\Contributions\Exception\SubmissionClosed;
use App\Contributions\ReadModel\SubmissionDetail;
use App\Contributions\ReadModel\SubmissionQuery;
use App\Contributions\ValueObject\InvitationKind;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * Saving and sending a questionnaire (#98, R-91, R-94, R-101).
 */
final class QuestionnaireCommandsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use RollsBackDatabase;

    private const array COMPLETE = [
        'full_name' => 'Anna Muster',
        'email' => 'anna@example.ch',
        'profession' => 'dj_music',
        'portrait' => 'Ich lege auf.',
        'location' => ['text' => 'Waldhaus', 'venue' => null],
        'media_rights' => true,
        'text_exclusivity' => true,
    ];

    public function test_the_first_save_begins_and_later_ones_keep_the_other_answers(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $id = InvitationFactory::new()->opened()->create()->id();

        self::assertTrue($this->dispatch(new SaveStep($id, ['profession' => 'dj_music', 'dj_noise_curfew' => 'Bis 2 Uhr'], 2)));
        self::assertSame('started', $this->invitation($id)['state']);

        self::mockTime('2027-01-02 10:00:00 UTC');
        self::assertFalse($this->dispatch(new SaveStep($id, ['profession' => 'officiant', 'company' => ''], 5)));

        $detail = $this->submissions()->byInvitation($id);
        self::assertNotNull($detail);
        self::assertEquals(['profession' => 'officiant', 'dj_noise_curfew' => 'Bis 2 Uhr', 'company' => ''], $detail->answers);
        self::assertSame(5, $detail->currentStep);
        self::assertNull($detail->submittedAt);
        self::assertSame('2027-01-02', substr((string) $this->invitation($id)['last_activity_at'], 0, 10));
    }

    public function test_an_empty_save_stores_an_object(): void
    {
        $id = InvitationFactory::createOne()->id();
        $this->dispatch(new SaveStep($id, [], 1));

        self::assertSame('{}', $this->connection->fetchOne('SELECT answers::text FROM contribution_submissions WHERE invitation_id = ?', [$id]));

        $this->em->clear();
        $this->dispatch(new SaveStep($id, [], 2));
        self::assertEquals(new SubmissionDetail([], 2, null), $this->submissions()->byInvitation($id));
    }

    public function test_an_incomplete_questionnaire_is_not_sent(): void
    {
        $incomplete = ['media_rights' => false] + self::COMPLETE;
        $id = $this->begun($incomplete);

        $this->assertRefused(QuestionnaireIncomplete::class, new SubmitQuestionnaire($id));
        self::assertSame('started', $this->invitation($id)['state']);
        self::assertNull($this->submissions()->byInvitation($id)?->submittedAt);
    }

    public function test_an_invitation_without_answers_or_without_questionnaire_is_not_sent(): void
    {
        $this->assertRefused(QuestionnaireIncomplete::class, new SubmitQuestionnaire(InvitationFactory::createOne()->id()));

        $guide = InvitationFactory::new()->started()->create(['kind' => InvitationKind::Guide]);
        QuestionnaireSubmissionFactory::new()->answers(self::COMPLETE, 7)->create(['invitation' => $guide]);
        $this->assertRefused(QuestionnaireIncomplete::class, new SubmitQuestionnaire($guide->id()));
    }

    public function test_a_complete_questionnaire_is_sent_once_and_then_closed(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $id = $this->begun(self::COMPLETE);

        self::assertTrue($this->dispatch(new SubmitQuestionnaire($id)));
        self::assertSame('submitted', $this->invitation($id)['state']);
        self::assertEquals(new \DateTimeImmutable('2027-01-01 10:00:00 UTC'), $this->submissions()->byInvitation($id)?->submittedAt);

        self::mockTime('2027-01-02 10:00:00 UTC');
        self::assertFalse($this->dispatch(new SubmitQuestionnaire($id)));
        self::assertEquals(new \DateTimeImmutable('2027-01-01 10:00:00 UTC'), $this->submissions()->byInvitation($id)?->submittedAt);

        $this->assertRefused(SubmissionClosed::class, new SaveStep($id, ['full_name' => 'Jemand'], 1));
        self::assertSame('Anna Muster', $this->submissions()->byInvitation($id)?->answers['full_name'] ?? null);
    }

    /**
     * Two taps on «absenden»: this request holds the submission as it was before the other one sent it.
     */
    public function test_a_submission_that_another_request_has_sent_is_not_sent_again(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $id = $this->begun([]);
        $this->dispatch(new SaveStep($id, self::COMPLETE, 7));
        $this->connection->executeStatement("UPDATE contribution_submissions SET submitted_at = '2027-01-01 09:59:59+00' WHERE invitation_id = ?", [$id]);
        $this->connection->executeStatement("UPDATE contribution_invitations SET state = 'submitted' WHERE id = ?", [$id]);

        self::assertFalse($this->dispatch(new SubmitQuestionnaire($id)));
        self::assertEquals(new \DateTimeImmutable('2027-01-01 09:59:59 UTC'), $this->submissions()->byInvitation($id)?->submittedAt);
        $this->assertRefused(SubmissionClosed::class, new SaveStep($id, ['full_name' => 'Jemand'], 1));
    }

    public function test_neither_command_is_audited(): void
    {
        $id = $this->begun(self::COMPLETE);
        $this->dispatch(new SaveStep($id, [], 7));
        $this->dispatch(new SubmitQuestionnaire($id));

        self::assertSame(0, $this->connection->fetchOne('SELECT COUNT(*) FROM admin_audit_log WHERE subject_id = ?', [$id]));
    }

    public function test_deleting_the_invitation_deletes_the_answers(): void
    {
        $id = QuestionnaireSubmissionFactory::new()->answers(self::COMPLETE, 7)->submitted()->create();
        $invitationId = (string) $this->connection->fetchOne('SELECT invitation_id FROM contribution_submissions WHERE id = ?', [$id->id()]);
        self::assertNotNull($this->submissions()->byInvitation($invitationId)?->submittedAt);

        $this->dispatch(new DeleteInvitation($invitationId));

        self::assertNull($this->submissions()->byInvitation($invitationId));
        self::assertNull($this->submissions()->byInvitation('keine-id'));
    }

    /**
     * @param array<string, mixed> $answers
     */
    private function begun(array $answers): string
    {
        $invitation = InvitationFactory::new()->started()->create();
        QuestionnaireSubmissionFactory::new()->answers($answers, 7)->create(['invitation' => $invitation]);

        return $invitation->id();
    }

    /**
     * @param class-string<\Throwable> $exception
     */
    private function assertRefused(string $exception, object $command): void
    {
        try {
            $this->dispatch($command);
            self::fail('The command was accepted.');
        } catch (HandlerFailedException $failed) {
            self::assertInstanceOf($exception, $failed->getPrevious());
        }
    }

    private function dispatch(object $command): mixed
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus->dispatch($command)->last(HandledStamp::class)?->getResult();
    }

    /**
     * @return array<string, mixed>
     */
    private function invitation(string $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT state, last_activity_at FROM contribution_invitations WHERE id = ?', [$id]);
        self::assertIsArray($row);

        return $row;
    }

    private function submissions(): SubmissionQuery
    {
        return new SubmissionQuery($this->connection);
    }
}
