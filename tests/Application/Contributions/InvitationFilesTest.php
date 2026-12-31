<?php

declare(strict_types=1);

namespace App\Tests\Application\Contributions;

use App\Admin\ValueObject\AdminRole;
use App\Contributions\Command\PurgeContributions;
use App\Contributions\Entity\Invitation;
use App\Contributions\FileStore;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\StoredFileFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Contributions\QuestionnaireFiles;
use App\Tests\Support\Media\TestImages;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * Who gets an uploaded file, and how (#102, #105, #107, R-93, S30).
 */
final class InvitationFilesTest extends WebTestCase
{
    use AdminSession;
    use ClockSensitiveTrait;
    use Factories;

    public function test_the_person_sees_the_original_and_the_preview(): void
    {
        $invitation = InvitationFactory::new()->started()->create();
        $bytes = TestImages::jpeg();
        $file = $this->store($invitation, 'Fest.jpg', $bytes);

        $this->client->request('GET', self::holder($invitation, $file, 'original'));
        self::assertResponseIsSuccessful();
        self::assertSame($bytes, $this->client->getInternalResponse()->getContent());
        self::assertResponseHeaderSame('Content-Type', 'image/jpeg');
        self::assertStringStartsWith('inline;', $this->disposition());
        $this->assertPrivate();

        $this->client->request('GET', self::holder($invitation, $file, 'vorschau'));
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/jpeg');
        self::assertSame(360, (getimagesizefromstring($this->client->getInternalResponse()->getContent()) ?: [0])[0]);
        $this->assertPrivate();
    }

    public function test_a_heic_photo_is_a_download_without_preview(): void
    {
        $invitation = InvitationFactory::new()->started()->create();
        $file = $this->store($invitation, 'IMG_1.HEIC', QuestionnaireFiles::heic(), 'image/heic');

        $this->client->request('GET', self::holder($invitation, $file, 'original'));
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/heic');
        self::assertStringStartsWith('attachment;', $this->disposition());

        $this->client->request('GET', self::holder($invitation, $file, 'vorschau'));
        self::assertResponseStatusCodeSame(404);
    }

    public function test_without_a_usable_link_of_that_invitation_there_is_no_file(): void
    {
        $invitation = InvitationFactory::new()->started()->create();
        $file = $this->store($invitation, 'Fest.jpg', TestImages::jpeg());
        $locked = InvitationFactory::new()->started()->locked()->create();
        $expired = InvitationFactory::new()->expired()->create();

        foreach ([
            'unknown token' => '/einladung/unbekannt/dateien/'.$file.'/original',
            'another invitation' => self::holder(InvitationFactory::createOne(), $file, 'original'),
            'locked' => self::holder($locked, $this->store($locked, 'a.jpg', TestImages::jpeg()), 'original'),
            'expired' => self::holder($expired, $this->store($expired, 'a.jpg', TestImages::jpeg()), 'original'),
            'unknown file' => self::holder($invitation, EntityId::generate(), 'original'),
            'no UUID' => self::holder($invitation, 'x', 'original'),
            'not on disk' => self::holder($invitation, StoredFileFactory::createOne(['invitation' => $invitation])->id(), 'original'),
        ] as $case => $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(404, $case);
            self::assertSelectorTextContains('h1', 'nicht mehr gültig', $case);
        }
    }

    public function test_after_sending_the_link_opens_no_file(): void
    {
        $invitation = InvitationFactory::new()->submitted()->create();
        $file = $this->store($invitation, 'Fest.jpg', TestImages::jpeg());
        QuestionnaireSubmissionFactory::new()->submitted()->create(['invitation' => $invitation]);

        $this->client->request('GET', self::holder($invitation, $file, 'original'));

        self::assertResponseRedirects('/einladung/'.$invitation->token().'/danke');
    }

    public function test_staff_download_the_file_as_sent_with_its_name(): void
    {
        $invitation = InvitationFactory::new()->started()->create();
        $file = $this->store($invitation, 'Apéro Wäggital 100%.HEIC', QuestionnaireFiles::heic(), 'image/heic');
        $this->logInAs(AdminRole::Editor);

        $this->client->request('GET', self::staff($invitation, $file, 'herunterladen'));

        self::assertResponseIsSuccessful();
        self::assertSame(QuestionnaireFiles::heic(), $this->client->getInternalResponse()->getContent());
        self::assertResponseHeaderSame('Content-Type', 'image/heic');
        self::assertSame("attachment; filename=photo-{$file}.heic; filename*=utf-8''Ap%C3%A9ro%20W%C3%A4ggital%20100%25.HEIC", $this->disposition());
        $this->assertPrivate();
    }

    public function test_staff_view_a_jpeg_also_after_sending_and_download_it(): void
    {
        $invitation = InvitationFactory::new()->submitted()->create();
        $file = $this->store($invitation, 'Fest.jpg', TestImages::jpeg());
        QuestionnaireSubmissionFactory::new()->submitted()->create(['invitation' => $invitation]);
        $this->logInAs(AdminRole::Editor);

        foreach (['vorschau' => '', 'original' => 'inline', 'herunterladen' => 'attachment'] as $variant => $disposition) {
            $this->client->request('GET', self::staff($invitation, $file, $variant));
            self::assertResponseIsSuccessful($variant);
            self::assertResponseHeaderSame('Content-Type', 'image/jpeg');
            self::assertSame($disposition, explode(';', $this->disposition())[0]);
        }

        foreach ([self::staff(InvitationFactory::createOne(), $file, 'original'), self::staff($invitation, EntityId::generate(), 'original')] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function test_without_a_staff_login_the_address_leads_to_the_login(): void
    {
        $invitation = InvitationFactory::new()->started()->create();
        $file = $this->store($invitation, 'Fest.jpg', TestImages::jpeg());

        $this->client->request('GET', self::staff($invitation, $file, 'original'));

        self::assertResponseRedirects('/admin/login');
    }

    public function test_a_video_answers_a_range_for_the_person_and_for_staff(): void
    {
        $invitation = InvitationFactory::new()->started()->create();
        $bytes = QuestionnaireFiles::mp4().implode('', range('a', 'z'));
        $size = \strlen($bytes);
        $video = $this->video($invitation, 'Fest Trailer.mp4', $bytes, $size);
        $this->logInAs(AdminRole::Editor);

        foreach ([self::holder($invitation, $video, 'original'), self::staff($invitation, $video, 'original')] as $url) {
            $this->client->request('GET', $url, server: ['HTTP_RANGE' => 'bytes=10-19']);
            self::assertResponseStatusCodeSame(206, $url);
            self::assertResponseHeaderSame('Content-Range', 'bytes 10-19/'.$size);
            self::assertSame(substr($bytes, 10, 10), $this->client->getInternalResponse()->getContent());

            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(200, $url);
            self::assertResponseHeaderSame('Accept-Ranges', 'bytes');
            self::assertResponseHeaderSame('Content-Type', 'video/mp4');
            self::assertStringStartsWith('inline;', $this->disposition());
            self::assertSame($bytes, $this->client->getInternalResponse()->getContent());
            $this->assertPrivate();
        }

        $this->client->request('GET', self::staff($invitation, $video, 'herunterladen'));
        self::assertResponseIsSuccessful();
        self::assertSame("attachment; filename=video-{$video}.mp4; filename*=utf-8''Fest%20Trailer.mp4", $this->disposition());
    }

    public function test_an_unfinished_video_answers_404(): void
    {
        $invitation = InvitationFactory::new()->started()->create();
        $video = $this->video($invitation, 'Fest.mp4', QuestionnaireFiles::mp4(), 1000);
        $this->logInAs(AdminRole::Editor);

        foreach ([self::holder($invitation, $video, 'original'), self::staff($invitation, $video, 'original'), self::staff($invitation, $video, 'herunterladen')] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(404, $url);
        }
    }

    public function test_a_deleted_video_shows_its_date_and_opens_nowhere(): void
    {
        self::mockTime('2027-01-02 10:00:00 UTC');
        $invitation = InvitationFactory::new()->submitted()->create();
        QuestionnaireSubmissionFactory::new()->submitted()->create(['invitation' => $invitation]);
        $video = $this->video($invitation, 'Fest.mp4', QuestionnaireFiles::mp4(), \strlen(QuestionnaireFiles::mp4()));
        self::mockTime('2027-04-03 10:00:00 UTC');
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new PurgeContributions());
        $this->logInAs(AdminRole::Editor);

        $this->client->request('GET', '/admin/einladungen/'.$invitation->id());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#invitation-files', 'Fest.mp4');
        self::assertSelectorTextContains('#invitation-files', 'gelöscht am 03.04.2027');
        self::assertSelectorNotExists('#invitation-files video');
        self::assertSelectorNotExists('#invitation-files a[href*="'.$video.'"]');

        foreach (['original', 'herunterladen'] as $variant) {
            $this->client->request('GET', self::staff($invitation, $video, $variant));
            self::assertResponseStatusCodeSame(404, $variant);
        }
    }

    /**
     * @param string $bytes the first piece; the video is complete when it has `$size` bytes
     */
    private function video(Invitation $invitation, string $name, string $bytes, int $size): string
    {
        $video = StoredFileFactory::new()->video($size, \strlen($bytes))->create(['invitation' => $invitation, 'originalName' => $name]);
        $store = self::getContainer()->get(FileStore::class);
        self::assertInstanceOf(FileStore::class, $store);
        $piece = tempnam(sys_get_temp_dir(), 'piece-');
        self::assertIsString($piece);
        file_put_contents($piece, $bytes);
        $store->append($invitation->id(), $video->storedName(), 0, $piece, $size);
        unlink($piece);

        return $video->id();
    }

    private function store(Invitation $invitation, string $name, string $bytes, string $mimeType = 'image/jpeg'): string
    {
        return QuestionnaireFiles::store(self::getContainer(), $invitation->id(), $name, $bytes, $mimeType);
    }

    private static function holder(Invitation $invitation, string $file, string $variant): string
    {
        return \sprintf('/einladung/%s/dateien/%s/%s', $invitation->token(), $file, $variant);
    }

    private static function staff(Invitation $invitation, string $file, string $variant): string
    {
        return \sprintf('/admin/einladungen/%s/dateien/%s/%s', $invitation->id(), $file, $variant);
    }

    private function disposition(): string
    {
        return (string) $this->client->getResponse()->headers->get('Content-Disposition');
    }

    private function assertPrivate(): void
    {
        $headers = $this->client->getResponse()->headers;
        self::assertSame('nosniff', $headers->get('X-Content-Type-Options'));
        self::assertTrue($headers->hasCacheControlDirective('no-store'));
        self::assertTrue($headers->hasCacheControlDirective('private'));
        self::assertFalse($headers->hasCacheControlDirective('public'));
        self::assertStringContainsString('noindex', (string) $headers->get('X-Robots-Tag'));
    }
}
