<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Cms\Command\DeleteExpertReport;
use App\Cms\Command\SaveAuthor;
use App\Contributions\Command\SubmitQuestionnaire;
use App\Contributions\Command\TakeOverExpertReport;
use App\Contributions\Exception\TakeOverRefused;
use App\Contributions\FileStore;
use App\Contributions\ReadModel\SubmissionQuery;
use App\Contributions\ValueObject\FileKind;
use App\Contributions\ValueObject\InvitationKind;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\VenueFactory;
use App\Media\MediaPaths;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Contributions\QuestionnaireFiles;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use App\Venues\Entity\Venue;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * A sent Location-Empfehlung becomes a draft (#106, R-96, R-102).
 */
final class TakeOverExpertReportTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase {
        setUp as private openTransaction;
        tearDown as private rollBack;
    }

    private MediaPaths $paths;
    private FileStore $store;
    private Venue $venue;

    /** @var list<string> */
    private array $invitations = [];

    protected function setUp(): void
    {
        $this->openTransaction();
        $paths = self::getContainer()->get(MediaPaths::class);
        $store = self::getContainer()->get(FileStore::class);
        self::assertInstanceOf(MediaPaths::class, $paths);
        self::assertInstanceOf(FileStore::class, $store);
        $this->paths = $paths;
        $this->store = $store;
        $this->venue = VenueFactory::createOne(['name' => 'Moschti Stäfa']);
    }

    protected function tearDown(): void
    {
        array_map($this->store->removeAll(...), $this->invitations);
        MediaFiles::removeDirectory($this->paths->mediaRoot().'/authors');
        MediaFiles::removeDirectory($this->paths->authorPhotoDirectory());
        $this->rollBack();
    }

    public function test_a_new_author_and_an_unpublished_report_are_made_from_the_answers(): void
    {
        $id = $this->sent([
            'website' => 'www.example.ch/anna',
            'instagram' => '@anna.muster',
            'why_special' => 'Der Garten.',
            'dj_noise_curfew' => 'Bis 2 Uhr',
            'photo_light' => 'Eine Antwort der früheren Tätigkeit',
            'links' => ['https://example.ch/fotos', 'vimeo.com/76979871', 'https://youtu.be/dQw4w9WgXcQ'],
        ], photo: TestImages::jpeg(800, 400));

        self::assertFalse($this->dispatch(new TakeOverExpertReport($id)));

        $author = $this->only('SELECT id, slug, name, role, bio, link_url, instagram, photo_extension FROM authors');
        $authorId = array_shift($author);
        self::assertSame([
            'slug' => 'anna-muster',
            'name' => 'Anna Muster',
            'role' => 'DJ und Musik',
            'bio' => 'Ich lege auf.',
            'link_url' => 'https://www.example.ch/anna',
            'instagram' => 'https://www.instagram.com/anna.muster',
            'photo_extension' => 'jpg',
        ], $author);
        $report = $this->only('SELECT id, slug, h1, body, video_url, venue_id, author_id, published_on FROM expert_reports');
        $reportId = array_shift($report);
        $body = $report['body'];
        unset($report['body']);
        self::assertSame([
            'slug' => 'moschti-staefa',
            'h1' => 'Moschti Stäfa: Empfehlung von Anna Muster',
            'video_url' => 'https://vimeo.com/76979871',
            'venue_id' => $this->venue->id(),
            'author_id' => $authorId,
            'published_on' => null,
        ], $report);
        self::assertIsString($body);
        self::assertMatchesRegularExpression('/\A## [^\n]+\n\nDer Garten\.\n\n## [^\n]+\n\nBis 2 Uhr\z/', $body);
        self::assertStringNotContainsString('questionnaire.', $body);
        self::assertSame($reportId, new SubmissionQuery($this->connection)->byInvitation($id)?->expertReportId);
    }

    public function test_an_existing_author_is_used_as_it_is(): void
    {
        $author = $this->dispatch(new SaveAuthor(null, 'anna', 'Anna', null, null, null));
        self::assertIsString($author);

        self::assertFalse($this->dispatch(new TakeOverExpertReport($this->sent(photo: TestImages::pngHeaderOnly(800, 400)), $author)));

        self::assertSame(['id' => $author, 'name' => 'Anna', 'photo' => null], $this->only('SELECT id, name, photo FROM authors'));
        self::assertSame(['author_id' => $author], $this->only('SELECT author_id FROM expert_reports'));
    }

    public function test_a_free_profession_is_the_role_and_unreadable_addresses_are_left_out(): void
    {
        $this->dispatch(new TakeOverExpertReport($this->sent([
            'profession' => 'other',
            'profession_other' => 'Zauberer',
            'website' => 'www.',
            'instagram' => 'https://www.instagram.com/p/Cabc123/',
            'links' => ['https://example.ch/fotos'],
        ])));

        self::assertSame(['role' => 'Zauberer', 'link_url' => null, 'instagram' => null], $this->only('SELECT role, link_url, instagram FROM authors'));
        self::assertSame(['video_url' => null, 'body' => 'Keine Antworten im Fragebogen.'], $this->only('SELECT video_url, body FROM expert_reports'));
    }

    public function test_a_location_in_free_text_needs_a_venue_from_staff(): void
    {
        $this->assertRefused('venue_missing', new TakeOverExpertReport($this->sent(['location' => ['text' => 'Waldhaus', 'venue' => null]])));
    }

    public function test_an_answer_whose_venue_was_deleted_counts_as_free_text(): void
    {
        $this->assertRefused('venue_missing', new TakeOverExpertReport($this->sent(['location' => ['text' => 'Waldhaus', 'venue' => EntityId::generate()]])));
    }

    public function test_the_venue_of_staff_counts_only_without_one_in_the_answers(): void
    {
        $other = VenueFactory::createOne()->id();

        $this->dispatch(new TakeOverExpertReport($this->sent(['location' => ['text' => 'Waldhaus', 'venue' => null]]), venueId: $other));
        self::assertSame(['venue_id' => $other], $this->only('SELECT venue_id FROM expert_reports'));

        $this->dispatch(new TakeOverExpertReport($this->sent(), venueId: $other));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM expert_reports WHERE venue_id = ?', [$this->venue->id()]));
    }

    public function test_a_second_take_over_is_refused(): void
    {
        $id = $this->sent();
        $this->dispatch(new TakeOverExpertReport($id));

        $this->assertRefused('already_taken_over', new TakeOverExpertReport($id), 1);
    }

    public function test_after_the_draft_was_deleted_another_one_gets_free_slugs(): void
    {
        $id = $this->sent();
        $this->dispatch(new TakeOverExpertReport($id));
        $this->dispatch(new TakeOverExpertReport($this->sent()));
        $first = new SubmissionQuery($this->connection)->byInvitation($id)?->expertReportId;
        self::assertIsString($first);
        $this->nextRequest();
        $this->dispatch(new DeleteExpertReport($first, 'moschti-staefa'));
        self::assertNull(new SubmissionQuery($this->connection)->byInvitation($id)?->expertReportId);

        $this->nextRequest();
        $this->dispatch(new TakeOverExpertReport($id));

        self::assertSame(['anna-muster', 'anna-muster-2', 'anna-muster-3'], $this->connection->fetchFirstColumn('SELECT slug FROM authors ORDER BY slug'));
        self::assertSame(['moschti-staefa', 'moschti-staefa-2'], $this->connection->fetchFirstColumn('SELECT slug FROM expert_reports ORDER BY slug'));
    }

    public function test_answers_that_were_not_sent_are_refused(): void
    {
        $this->assertRefused('not_submitted', new TakeOverExpertReport($this->begun()));
    }

    public function test_a_guide_invitation_is_refused(): void
    {
        $guide = InvitationFactory::new()->submitted()->create(['kind' => InvitationKind::Guide]);
        QuestionnaireSubmissionFactory::new()->answers($this->complete(), 7)->submitted()->create(['invitation' => $guide]);

        $this->assertRefused('not_submitted', new TakeOverExpertReport($guide->id()));
    }

    public function test_a_portrait_that_is_too_long_for_an_author_is_refused(): void
    {
        $this->assertRefused('invalid', new TakeOverExpertReport($this->sent(['portrait' => str_repeat('a', 5001)])));
    }

    public function test_no_author_is_left_when_the_report_is_refused(): void
    {
        $codes = ['why_special', 'suited_for', 'not_suited_for', 'where_each_part', 'rain_plan', 'best_time'];

        $this->assertRefused('invalid', new TakeOverExpertReport($this->sent(array_fill_keys($codes, str_repeat('a', 9000)))));
    }

    public function test_an_author_photo_without_a_preview_is_left_out_and_reported(): void
    {
        self::assertTrue($this->dispatch(new TakeOverExpertReport($this->sent(photo: TestImages::pngHeaderOnly(800, 400)))));

        self::assertSame(['photo' => null], $this->only('SELECT photo FROM authors'));
    }

    public function test_a_deleted_author_photo_counts_as_none(): void
    {
        $id = $this->sent(photo: TestImages::jpeg(800, 400));
        $this->connection->executeStatement('UPDATE contribution_files SET deleted_at = now() WHERE invitation_id = ?', [$id]);

        self::assertFalse($this->dispatch(new TakeOverExpertReport($id)));

        self::assertSame(['photo' => null], $this->only('SELECT photo FROM authors'));
    }

    /**
     * @param array<string, mixed> $answers
     */
    private function sent(array $answers = [], ?string $photo = null): string
    {
        $id = $this->begun($answers);
        if (null !== $photo) {
            $mimeType = str_starts_with($photo, "\x89PNG") ? 'image/png' : 'image/jpeg';
            QuestionnaireFiles::store(self::getContainer(), $id, 'ich', $photo, $mimeType, FileKind::AuthorPhoto);
        }
        $this->dispatch(new SubmitQuestionnaire($id));

        return $id;
    }

    /**
     * @param array<string, mixed> $answers
     */
    private function begun(array $answers = []): string
    {
        $invitation = InvitationFactory::new()->started()->create(['kind' => InvitationKind::ExpertReport]);
        QuestionnaireSubmissionFactory::new()->answers([...$this->complete(), ...$answers], 7)->create(['invitation' => $invitation]);

        return $this->invitations[] = $invitation->id();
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
            'location' => ['text' => 'Moschti Stäfa', 'venue' => $this->venue->id()],
            'media_rights' => true,
            'text_exclusivity' => true,
        ];
    }

    /**
     * @param int $drafts how many authors and reports there are, before and after
     */
    private function assertRefused(string $reason, TakeOverExpertReport $command, int $drafts = 0): void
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
        self::assertSame($drafts, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM expert_reports'));
        self::assertSame($drafts, (int) $this->connection->fetchOne('SELECT COUNT(expert_report_id) FROM contribution_submissions'));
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
     * Staff delete a report in a request of its own, whose EntityManager does not hold the submission.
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
