<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Cms\Command\DeleteGuide;
use App\Contributions\Command\SubmitQuestionnaire;
use App\Contributions\Command\TakeOverGuide;
use App\Contributions\Command\TakeOverPhotos;
use App\Contributions\FileStore;
use App\Contributions\ReadModel\SubmissionQuery;
use App\Contributions\ValueObject\InvitationKind;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\TopicFactory;
use App\Media\MediaPaths;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Contributions\QuestionnaireFiles;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * The photos of a Hochzeitstipp become article images, ten at a time (#108, R-107).
 */
final class TakeOverPhotosTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase {
        setUp as private openTransaction;
        tearDown as private rollBack;
    }

    private MediaPaths $paths;
    private FileStore $store;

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
    }

    protected function tearDown(): void
    {
        array_map($this->store->removeAll(...), $this->invitations);
        MediaFiles::removeDirectory($this->paths->mediaRoot().'/articles');
        MediaFiles::removeDirectory($this->paths->articleImageDirectory());
        $this->rollBack();
    }

    public function test_every_readable_photo_becomes_one_image_in_batches(): void
    {
        $id = $this->sent(photos: 11, heic: true);
        self::assertSame(0, $this->dispatch(new TakeOverPhotos($id)), 'There is no guide yet.');
        self::assertSame([], $this->basenames());

        $this->dispatch(new TakeOverGuide($id));
        self::assertSame(10, $this->dispatch(new TakeOverPhotos($id)));
        self::assertSame(1, $this->dispatch(new TakeOverPhotos($id)));
        self::assertSame(0, $this->dispatch(new TakeOverPhotos($id)));

        $basenames = $this->basenames();
        self::assertCount(11, $basenames);
        $images = new SubmissionQuery($this->connection)->byInvitation($id)->articleImages ?? [];
        self::assertEqualsCanonicalizing($basenames, array_values($images));
        self::assertEqualsCanonicalizing(
            $this->connection->fetchFirstColumn("SELECT id FROM contribution_files WHERE invitation_id = ? AND mime_type = 'image/jpeg'", [$id]),
            array_keys($images),
        );

        $guide = $this->connection->fetchAssociative('SELECT id, slug FROM guides');
        self::assertIsArray($guide);
        $this->nextRequest();
        $this->dispatch(new DeleteGuide((string) $guide['id'], (string) $guide['slug']));
        $this->nextRequest();
        $this->dispatch(new TakeOverGuide($id));
        self::assertSame(0, $this->dispatch(new TakeOverPhotos($id)));
        self::assertSame($basenames, $this->basenames());
    }

    public function test_a_deleted_photo_is_skipped(): void
    {
        $id = $this->sent(photos: 2, heic: false);
        $deleted = $this->connection->fetchOne("SELECT id FROM contribution_files WHERE original_name = '1.jpg'");
        self::assertIsString($deleted);
        // As if its bytes could not be removed: the row alone decides.
        $this->connection->executeStatement('UPDATE contribution_files SET deleted_at = now() WHERE id = ?', [$deleted]);

        $this->dispatch(new TakeOverGuide($id));

        self::assertSame(1, $this->dispatch(new TakeOverPhotos($id)));
        self::assertArrayNotHasKey($deleted, new SubmissionQuery($this->connection)->byInvitation($id)->articleImages ?? []);
    }

    private function sent(int $photos, bool $heic): string
    {
        $invitation = InvitationFactory::new()->started()->create(['kind' => InvitationKind::Guide, 'topic' => TopicFactory::createOne()]);
        $id = $this->invitations[] = $invitation->id();
        QuestionnaireSubmissionFactory::new()->answers($this->complete(), 4)->create(['invitation' => $invitation]);
        $jpeg = TestImages::jpeg(400, 200);
        for ($number = 1; $number <= $photos; ++$number) {
            QuestionnaireFiles::store(self::getContainer(), $id, "{$number}.jpg", $jpeg);
        }
        if ($heic) {
            QuestionnaireFiles::store(self::getContainer(), $id, 'IMG_1.HEIC', QuestionnaireFiles::heic(), 'image/heic');
        }
        $this->dispatch(new SubmitQuestionnaire($id));

        return $id;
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
     * @return list<mixed>
     */
    private function basenames(): array
    {
        return $this->connection->fetchFirstColumn('SELECT basename FROM article_images ORDER BY basename');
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
