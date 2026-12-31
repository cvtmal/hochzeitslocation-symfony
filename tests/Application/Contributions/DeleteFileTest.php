<?php

declare(strict_types=1);

namespace App\Tests\Application\Contributions;

use App\Admin\ValueObject\AdminRole;
use App\Contributions\Entity\Invitation;
use App\Contributions\FileStore;
use App\Contributions\ValueObject\FileKind;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\StoredFileFactory;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Media\TestImages;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * Staff delete a single file of a sent questionnaire, and see when its videos go by themselves (GH-38).
 */
final class DeleteFileTest extends WebTestCase
{
    use AdminSession;
    use ClockSensitiveTrait;
    use Factories;

    public function test_the_dialog_deletes_the_photo_and_keeps_its_row(): void
    {
        self::mockTime('2027-01-02 10:00:00 UTC');
        $invitation = $this->sent();
        $photo = $this->photo($invitation, 'Fest.jpg');
        $other = $this->photo($invitation, 'Torte.jpg');
        self::assertCount(4, $this->stored($invitation));
        $this->logInAs(AdminRole::Editor);

        $dialog = $this->screen($invitation)->filter('#file-delete-'.$photo);
        self::assertStringContainsString('«Fest.jpg» wird gelöscht. Das lässt sich nicht rückgängig machen. Ein schon angelegter Entwurf bleibt', $dialog->text());
        $this->client->submit($dialog->filter('form[method="post"]')->form());

        self::assertResponseRedirects('/admin/einladungen/'.$invitation->id(), 303);
        $crawler = $this->client->followRedirect();
        self::assertSame('«Fest.jpg» gelöscht.', $crawler->filter('.toast')->text());
        $row = $crawler->filter('#invitation-files tbody tr')->eq(0);
        self::assertStringContainsString('gelöscht am 02.01.2027', $row->text());
        self::assertStringContainsString('Fest.jpg', $row->text());
        self::assertCount(0, $row->filter('a, img, button'));
        self::assertCount(0, $crawler->filter('#file-delete-'.$photo));
        self::assertCount(1, $crawler->filter('#file-delete-'.$other));
        self::assertSame([$other.'.jpg', $other.'.preview.jpg'], $this->stored($invitation));
        foreach (['vorschau', 'original', 'herunterladen'] as $variant) {
            $this->client->request('GET', self::address($invitation, $photo).$variant);
            self::assertResponseStatusCodeSame(404, $variant);
        }

        $audit = $this->connection->fetchAllAssociative("SELECT subject_id, changes FROM admin_audit_log WHERE changes->>'action' = 'delete_file'");
        self::assertCount(1, $audit);
        self::assertSame($invitation->id(), $audit[0]['subject_id']);
        self::assertStringContainsString($photo, (string) $audit[0]['changes']);
        self::assertStringNotContainsString('Fest', (string) $audit[0]['changes']);
    }

    public function test_a_second_click_changes_nothing(): void
    {
        self::mockTime('2027-01-02 10:00:00 UTC');
        $invitation = $this->sent();
        $photo = $this->photo($invitation, 'Fest.jpg');
        $this->logInAs(AdminRole::Editor);
        $form = $this->screen($invitation)->filter('#file-delete-'.$photo.' form[method="post"]')->form();
        $this->client->submit($form);
        self::mockTime('2027-01-03 10:00:00 UTC');

        $this->client->submit($form);

        self::assertResponseRedirects('/admin/einladungen/'.$invitation->id(), 303);
        self::assertStringStartsWith('2027-01-02', (string) $this->deletedAt($photo));
    }

    public function test_only_staff_with_the_token_delete(): void
    {
        $invitation = $this->sent();
        $photo = $this->photo($invitation, 'Fest.jpg');

        $this->client->request('POST', self::address($invitation, $photo).'loeschen');
        self::assertResponseRedirects('/admin/login');

        $this->logInAs(AdminRole::Editor);
        $this->client->request('POST', self::address($invitation, $photo).'loeschen', ['_token' => 'falsch']);
        self::assertResponseRedirects('/admin/einladungen/'.$invitation->id());
        self::assertStringContainsString('Das hat nicht geklappt', $this->client->followRedirect()->filter('.toast')->text());

        self::assertNull($this->deletedAt($photo));
        self::assertCount(2, $this->stored($invitation));
    }

    public function test_a_file_of_another_invitation_or_of_an_unsent_questionnaire_stays(): void
    {
        $invitation = $this->sent();
        $own = $this->photo($invitation, 'Fest.jpg');
        $foreign = $this->photo($this->sent(), 'Fremd.jpg');
        $begun = InvitationFactory::new()->started()->create();
        QuestionnaireSubmissionFactory::createOne(['invitation' => $begun]);
        $unsent = $this->photo($begun, 'Offen.jpg');
        $unfinished = StoredFileFactory::new()->video(1000, 400)->create(['invitation' => $invitation])->id();
        $this->logInAs(AdminRole::Editor);
        self::assertCount(0, $this->screen($begun)->filter('#invitation-files button'));
        $crawler = $this->screen($invitation);
        self::assertCount(1, $crawler->filter('#invitation-files button'));
        $token = $crawler->filter('#file-delete-'.$own.' [name="_token"]')->attr('value');

        foreach ([[$invitation, $foreign], [$begun, $unsent], [$invitation, $unfinished]] as [$of, $file]) {
            $this->client->request('POST', self::address($of, $file).'loeschen', ['_token' => $token]);

            self::assertResponseStatusCodeSame(404);
            self::assertNull($this->deletedAt($file));
        }
    }

    public function test_each_video_that_is_left_shows_when_it_goes(): void
    {
        self::mockTime('2027-01-02 10:00:00 UTC');
        $invitation = $this->sent();
        StoredFileFactory::new()->video(1000, 1000)->create(['invitation' => $invitation, 'originalName' => 'A.mp4']);
        StoredFileFactory::new()->video(1000, 400)->create(['invitation' => $invitation, 'originalName' => 'B.mp4']);
        StoredFileFactory::createOne(['invitation' => $invitation, 'originalName' => 'C.jpg', 'kind' => FileKind::Photo]);
        $begun = InvitationFactory::new()->started()->create();
        StoredFileFactory::new()->video(1000, 1000)->create(['invitation' => $begun]);
        $this->logInAs(AdminRole::Editor);

        $dates = $this->screen($invitation)->filter('#invitation-files tbody tr')->each(static fn (Crawler $row): bool => str_contains($row->text(), 'wird am 02.04.2027 gelöscht'));

        self::assertSame([true, false, false], $dates);
        self::assertStringNotContainsString('wird am', $this->screen($begun)->filter('#invitation-files')->text());
    }

    private function sent(): Invitation
    {
        $invitation = InvitationFactory::new()->submitted()->create();
        QuestionnaireSubmissionFactory::new()->submitted()->create(['invitation' => $invitation]);

        return $invitation;
    }

    private function photo(Invitation $invitation, string $name): string
    {
        // Not through `StoreFiles`, which takes nothing after sending.
        $photo = StoredFileFactory::createOne(['invitation' => $invitation, 'originalName' => $name]);
        $store = self::getContainer()->get(FileStore::class);
        self::assertInstanceOf(FileStore::class, $store);
        $source = tempnam(sys_get_temp_dir(), 'photo-');
        self::assertIsString($source);
        file_put_contents($source, TestImages::jpeg());
        $store->put($invitation->id(), $photo->storedName(), $source, 'image/jpeg');
        unlink($source);

        return $photo->id();
    }

    private function screen(Invitation $invitation): Crawler
    {
        $crawler = $this->client->request('GET', '/admin/einladungen/'.$invitation->id());
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private static function address(Invitation $invitation, string $file): string
    {
        return \sprintf('/admin/einladungen/%s/dateien/%s/', $invitation->id(), $file);
    }

    private function deletedAt(string $file): ?string
    {
        $value = $this->connection->fetchOne("SELECT deleted_at AT TIME ZONE 'UTC' FROM contribution_files WHERE id = ?", [$file]);
        self::assertNotFalse($value, 'The row is gone.');

        return null === $value ? null : (string) $value;
    }

    /**
     * @return list<string> the names on disk
     */
    private function stored(Invitation $invitation): array
    {
        $store = self::getContainer()->get(FileStore::class);
        self::assertInstanceOf(FileStore::class, $store);
        $files = array_map(basename(...), glob(\dirname($store->path($invitation->id(), 'x')).'/*') ?: []);
        sort($files);

        return $files;
    }
}
