<?php

declare(strict_types=1);

namespace App\Tests\Application\Contributions;

use App\Contributions\Entity\Invitation;
use App\Contributions\FileStore;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\StoredFileFactory;
use App\Tests\Support\Contributions\QuestionnaireFiles;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use Doctrine\DBAL\Connection;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Zenstruck\Foundry\Test\Factories;

/**
 * Videos in pieces over HTTP (#105, R-92, R-98).
 */
final class QuestionnaireVideosTest extends WebTestCase
{
    use Factories;

    private const int PIECE = 8 * 1024 * 1024;

    private KernelBrowser $client;
    private Connection $connection;
    private string $uploads;

    protected function setUp(): void
    {
        $this->client = self::createClient([], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        $this->client->disableReboot();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
        $this->uploads = sys_get_temp_dir().'/questionnaire-videos-'.uniqid();

        $pool = self::getContainer()->get('cache.contribution_upload');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();
    }

    protected function tearDown(): void
    {
        MediaFiles::removeDirectory($this->uploads);
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_a_video_above_the_request_limit_arrives_in_pieces_after_an_interruption(): void
    {
        $invitation = $this->invitation();
        $sent = $this->film(27_000_000);

        $id = $this->announce($invitation, 'Fest.mp4', 27_000_000, 0);
        self::assertSame(self::PIECE, $this->send($invitation, $id, 0, $this->cut($sent, 0)));
        self::assertSame(2 * self::PIECE, $this->send($invitation, $id, self::PIECE, $this->cut($sent, self::PIECE)));

        // The connection drops; the page is loaded again and the same file is chosen.
        self::assertSame($id, $this->announce($invitation, 'Fest.mp4', 27_000_000, 2 * self::PIECE));
        for ($offset = 2 * self::PIECE; $offset < 27_000_000;) {
            $offset = $this->send($invitation, $id, $offset, $this->cut($sent, $offset));
        }

        self::assertSame(27_000_000, $offset);
        self::assertSame(hash_file('sha256', $sent), hash_file('sha256', $this->stored($invitation, $id.'.mp4')));
    }

    public function test_a_piece_with_a_wrong_offset_gets_the_right_one_and_changes_nothing(): void
    {
        $invitation = $this->invitation();
        $id = $this->announce($invitation, 'a.mp4', 1000, 0);
        $received = $this->send($invitation, $id, 0, QuestionnaireFiles::mp4());

        self::assertSame($received, $this->send($invitation, $id, 500, 'falsch'));
        self::assertSame($received, $this->send($invitation, $id, 0, 'falsch'));

        self::assertStringEqualsFile($this->stored($invitation, $id.'.mp4'), QuestionnaireFiles::mp4());
    }

    public function test_an_eleventh_video_and_one_above_2_gb_are_refused_with_a_sentence(): void
    {
        $invitation = $this->invitation();
        StoredFileFactory::new()->video(1000, 0)->many(9)->create(['invitation' => $invitation]);

        $this->client->request('POST', $this->address($invitation), ['name' => 'a.mp4', 'size' => '2000000001']);
        $this->assertAnswer(422, ['error' => 'Ein Video darf höchstens 2 GB gross sein.']);

        $this->announce($invitation, 'zehn.mp4', 2_000_000_000, 0);
        $this->client->request('POST', $this->address($invitation), ['name' => 'elf.mp4', 'size' => '1000']);
        $this->assertAnswer(422, ['error' => 'Du kannst höchstens 10 Videos hochladen.']);
        self::assertSame(10, $this->countFiles($invitation));
    }

    public function test_a_file_that_is_no_video_is_refused_and_removed(): void
    {
        $invitation = $this->invitation();
        $id = $this->announce($invitation, 'a.mp4', 1000, 0);

        $this->piece($invitation, $id, 0, 'Das ist ein Text.');

        $this->assertAnswer(422, ['error' => 'Dieses Format geht nicht. Möglich sind MP4, MOV und WebM.']);
        self::assertSame(0, $this->countFiles($invitation));
    }

    public function test_a_request_without_a_piece_keeps_the_video(): void
    {
        $invitation = $this->invitation();
        $id = $this->announce($invitation, 'a.mp4', 1000, 0);

        $this->client->request('POST', $this->address($invitation, $id), ['offset' => '0']);

        $this->assertAnswer(422, ['error' => 'Eine Datei kam nicht richtig an. Bitte lade sie nochmals hoch.']);
        self::assertSame(1, $this->countFiles($invitation));
    }

    public function test_a_name_with_broken_characters_is_stored_without_them(): void
    {
        $invitation = $this->invitation();

        $this->announce($invitation, "Fe\0st\xFF.mp4", 1000, 0);

        self::assertSame('Fest?.mp4', $this->connection->fetchOne('SELECT original_name FROM contribution_files WHERE invitation_id = ?', [$invitation->id()]));
    }

    public function test_an_unknown_link_or_video_answers_404_and_a_sent_questionnaire_409(): void
    {
        $this->client->request('POST', '/einladung/unbekannt/videos', ['name' => 'a.mp4', 'size' => '1000']);
        $this->assertAnswer(404, []);
        $this->client->request('POST', '/einladung/unbekannt/videos/x', ['offset' => '0']);
        $this->assertAnswer(404, []);

        $this->piece($this->invitation(), '0197f000-0000-7000-8000-000000000001', 0, QuestionnaireFiles::mp4());
        $this->assertAnswer(404, []);

        $sent = InvitationFactory::new()->submitted()->create();
        QuestionnaireSubmissionFactory::new()->submitted()->create(['invitation' => $sent]);
        $video = StoredFileFactory::new()->video(1000, 0)->create(['invitation' => $sent]);
        $this->client->request('POST', $this->address($sent), ['name' => 'a.mp4', 'size' => '1000']);
        $this->assertAnswer(409, []);
        $this->piece($sent, $video->id(), 0, QuestionnaireFiles::mp4());
        $this->assertAnswer(409, []);
    }

    private function invitation(): Invitation
    {
        return InvitationFactory::new()->started()->create();
    }

    private function address(Invitation $invitation, ?string $video = null): string
    {
        return '/einladung/'.$invitation->token().'/videos'.(null === $video ? '' : '/'.$video);
    }

    /**
     * @return string the video's id
     */
    private function announce(Invitation $invitation, string $name, int $size, int $received): string
    {
        $this->client->request('POST', $this->address($invitation), ['name' => $name, 'size' => (string) $size]);
        $answer = $this->answer();
        self::assertResponseStatusCodeSame(200);
        self::assertSame($received, $answer['received']);
        self::assertIsString($answer['id']);

        return $answer['id'];
    }

    /**
     * @return int how much the server has now
     */
    private function send(Invitation $invitation, string $video, int $offset, string $bytes): int
    {
        $this->piece($invitation, $video, $offset, $bytes);
        $answer = $this->answer();
        self::assertResponseStatusCodeSame(200);
        self::assertSame($video, $answer['id']);
        self::assertIsInt($answer['received']);

        return $answer['received'];
    }

    private function piece(Invitation $invitation, string $video, int $offset, string $bytes): void
    {
        $path = TestImages::write($this->uploads, uniqid('', true), $bytes);
        $this->client->request('POST', $this->address($invitation, $video), ['offset' => (string) $offset], ['piece' => new UploadedFile($path, 'blob', null, null, true)]);
    }

    /**
     * @param array<string, string> $content
     */
    private function assertAnswer(int $status, array $content): void
    {
        self::assertResponseStatusCodeSame($status);
        self::assertSame($content, $this->answer());
    }

    /**
     * @return array<mixed>
     */
    private function answer(): array
    {
        $response = $this->client->getResponse();
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $answer = json_decode((string) $response->getContent(), true);
        self::assertIsArray($answer);

        return $answer;
    }

    /**
     * No two pieces of it are equal.
     */
    private function film(int $size): string
    {
        $path = TestImages::write($this->uploads, 'film', QuestionnaireFiles::mp4());
        $file = fopen($path, 'a');
        self::assertIsResource($file);
        for ($written = \strlen(QuestionnaireFiles::mp4()), $i = 0; $written < $size; ++$i) {
            $written += (int) fwrite($file, substr(str_repeat(hash('sha256', (string) $i), 1024), 0, $size - $written));
        }
        fclose($file);

        return $path;
    }

    private function cut(string $path, int $offset): string
    {
        return (string) file_get_contents($path, offset: $offset, length: self::PIECE);
    }

    private function stored(Invitation $invitation, string $name): string
    {
        $store = self::getContainer()->get(FileStore::class);
        self::assertInstanceOf(FileStore::class, $store);

        return $store->path($invitation->id(), $name);
    }

    private function countFiles(Invitation $invitation): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM contribution_files WHERE invitation_id = ?', [$invitation->id()]);
    }
}
