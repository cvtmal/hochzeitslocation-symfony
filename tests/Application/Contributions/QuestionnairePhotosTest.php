<?php

declare(strict_types=1);

namespace App\Tests\Application\Contributions;

use App\Contributions\Entity\Invitation;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\StoredFileFactory;
use App\Tests\Support\Contributions\QuestionnaireFields;
use App\Tests\Support\Contributions\QuestionnaireFiles;
use App\Tests\Support\Media\TestImages;
use Doctrine\DBAL\Connection;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Zenstruck\Foundry\Test\Factories;

/**
 * Photos and the author photo in the questionnaire, without a script (#102, R-92, R-98).
 */
final class QuestionnairePhotosTest extends WebTestCase
{
    use Factories;

    private KernelBrowser $client;
    private Connection $connection;
    /** @var list<string> */
    private array $uploads = [];

    protected function setUp(): void
    {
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
        array_map(unlink(...), array_filter($this->uploads, is_file(...)));
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_an_upload_keeps_the_typed_text_and_stays_without_the_required_fields(): void
    {
        $invitation = InvitationFactory::createOne();

        $this->post($invitation, 1, ['upload' => '1', 'company' => 'Klangwerk', 'email' => ''], ['author_photo' => $this->upload('Ich.jpg')]);

        self::assertResponseRedirects($this->address($invitation, 1).'#dateien', 303);
        self::assertSame(['author_photo Ich.jpg'], $this->stored($invitation));
        $this->client->followRedirect();
        self::assertInputValueSame('questionnaire[company]', 'Klangwerk');
        self::assertInputValueSame('questionnaire[email]', '');
        self::assertSelectorTextContains('#dateien [data-uploads]', 'Ich.jpg');
    }

    public function test_the_ways_forwards_and_back_store_chosen_photos(): void
    {
        $invitation = $this->atStepSix();

        $this->post($invitation, 6, [], ['photos' => [$this->upload('a.jpg'), $this->upload('b.jpg')]]);
        self::assertResponseRedirects($this->address($invitation, 7), 303);
        $this->post($invitation, 6, ['back' => '1'], ['photos' => [$this->upload('c.jpg')]]);
        self::assertResponseRedirects($this->address($invitation, 5), 303);

        self::assertSame(['photo a.jpg', 'photo b.jpg', 'photo c.jpg'], $this->stored($invitation));
    }

    public function test_the_list_shows_a_preview_or_the_name_alone(): void
    {
        $invitation = $this->atStepSix();
        $jpeg = QuestionnaireFiles::store(self::getContainer(), $invitation->id(), 'Fest.jpg', TestImages::jpeg());
        $heic = QuestionnaireFiles::store(self::getContainer(), $invitation->id(), 'IMG_1.HEIC', QuestionnaireFiles::heic(), 'image/heic');

        $files = $this->client->request('GET', $this->address($invitation, 6))->filter('[data-uploads] li');

        self::assertCount(2, $files);
        $folder = '/einladung/'.$invitation->token().'/dateien/';
        self::assertSame($folder.$jpeg.'/vorschau', $files->eq(0)->filter('a img')->attr('src'));
        self::assertSame($folder.$jpeg.'/original', $files->eq(0)->filter('a')->attr('href'));
        self::assertCount(0, $files->eq(1)->filter('a, img'));
        self::assertStringContainsString('IMG_1.HEIC', $files->eq(1)->text());
        self::assertSame($heic, $files->eq(1)->filter('button[name="questionnaire[remove]"]')->attr('value'));
        self::assertSame('Entfernen: IMG_1.HEIC', $files->eq(1)->filter('button')->attr('aria-label'));
    }

    public function test_only_a_step_with_files_loads_the_script_and_gives_it_its_texts(): void
    {
        $invitation = $this->atStepSix();

        $page = $this->client->request('GET', $this->address($invitation, 6));
        self::assertCount(1, $page->filter('script[src*="questionnaire-photos"]'));
        $block = $page->filter('#dateien');
        self::assertSame('10000000', $block->attr('data-max-bytes'));
        self::assertSame('Foto %number% von %total% wird hochgeladen …', $block->attr('data-progress'));
        self::assertSame('"%name%" ist grösser als 10 MB.', $block->attr('data-too-large'));

        self::assertCount(0, $this->client->request('GET', $this->address($invitation, 2))->filter('script[src*="questionnaire-photos"]'));
    }

    public function test_remove_takes_one_photo_away_and_keeps_the_text(): void
    {
        $invitation = $this->atStepSix();
        $gone = QuestionnaireFiles::store(self::getContainer(), $invitation->id(), 'a.jpg', TestImages::jpeg());
        QuestionnaireFiles::store(self::getContainer(), $invitation->id(), 'b.jpg', TestImages::jpeg());

        $this->post($invitation, 6, ['remove' => $gone, 'photo_credit' => 'Studio Anna']);

        self::assertResponseRedirects($this->address($invitation, 6).'#dateien', 303);
        self::assertSame(['photo b.jpg'], $this->stored($invitation));
        $this->client->followRedirect();
        self::assertInputValueSame('questionnaire[photo_credit]', 'Studio Anna');
    }

    public function test_a_file_of_another_invitation_or_no_id_at_all_removes_nothing(): void
    {
        $other = InvitationFactory::createOne();
        $file = QuestionnaireFiles::store(self::getContainer(), $other->id(), 'fremd.jpg', TestImages::jpeg());
        $invitation = $this->atStepSix();
        QuestionnaireFiles::store(self::getContainer(), $invitation->id(), 'a.jpg', TestImages::jpeg());

        foreach ([$file, 'x', "a\0", ['x']] as $value) {
            $this->post($invitation, 6, ['remove' => $value]);
            self::assertResponseStatusCodeSame(303);
        }

        self::assertSame(['photo fremd.jpg'], $this->stored($other));
        self::assertSame(['photo a.jpg'], $this->stored($invitation));
    }

    public function test_the_31st_photo_is_refused_with_a_sentence_and_the_typed_text(): void
    {
        $invitation = $this->atStepSix();
        StoredFileFactory::createMany(30, ['invitation' => $invitation]);

        $this->post($invitation, 6, ['photo_credit' => 'Studio Anna'], ['photos' => [$this->upload('zuviel.jpg')]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('#questionnaire_photos_error', 'Du kannst höchstens 30 Fotos hochladen.');
        self::assertInputValueSame('questionnaire[photo_credit]', 'Studio Anna');
        self::assertCount(30, $this->stored($invitation));
    }

    public function test_one_bad_file_among_two_stores_neither(): void
    {
        $invitation = $this->atStepSix();

        $this->post($invitation, 6, ['photo_credit' => 'Studio Anna'], ['photos' => [$this->upload('a.jpg'), $this->upload('Preise.pdf', "%PDF-1.4\n")]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('#questionnaire_photos_error', '"Preise.pdf" geht nicht. Möglich sind JPEG, PNG, WebP und HEIC.');
        self::assertInputValueSame('questionnaire[photo_credit]', 'Studio Anna');
        self::assertSame([], $this->stored($invitation));
    }

    public function test_a_request_above_the_limit_of_php_says_so(): void
    {
        $invitation = $this->atStepSix();

        $this->client->request('POST', $this->address($invitation, 6), server: ['CONTENT_LENGTH' => '30000000']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('[role="alert"]', 'Auf einmal gehen höchstens 25 MB. Bitte wähle weniger Fotos.');
    }

    public function test_after_sending_nothing_is_stored(): void
    {
        $invitation = InvitationFactory::new()->submitted()->create();
        QuestionnaireSubmissionFactory::new()->submitted()->create(['invitation' => $invitation]);

        $this->post($invitation, 6, ['upload' => '1'], ['photos' => [$this->upload('a.jpg')]]);

        self::assertResponseRedirects('/einladung/'.$invitation->token().'/danke');
        self::assertSame([], $this->stored($invitation));
    }

    public function test_enter_in_a_text_field_presses_no_button_of_the_files(): void
    {
        $invitation = $this->atStepSix();

        foreach ([1, 6] as $step) {
            $first = $this->client->request('GET', $this->address($invitation, $step))->filter('main form [type="submit"]')->first();
            self::assertNull($first->attr('name'));
            self::assertSame('Weiter', $first->text());
        }
        self::assertSelectorExists('main form[enctype="multipart/form-data"] input[type="file"][multiple]');
        self::assertCount(1, $this->client->request('GET', $this->address($invitation, 2))->filter('main form button:not([name])'));
    }

    private function atStepSix(): Invitation
    {
        $invitation = InvitationFactory::createOne();
        for ($step = 1; $step <= 5; ++$step) {
            $this->post($invitation, $step);
        }
        self::assertResponseRedirects($this->address($invitation, 6), 303);

        return $invitation;
    }

    private function address(Invitation $invitation, int $step): string
    {
        return "/einladung/{$invitation->token()}/schritt/{$step}";
    }

    /**
     * @param array<string, mixed>                           $changes
     * @param array<string, UploadedFile|list<UploadedFile>> $files
     */
    private function post(Invitation $invitation, int $step, array $changes = [], array $files = []): void
    {
        $this->client->request('POST', $this->address($invitation, $step), QuestionnaireFields::step($step, $changes), ['questionnaire' => $files]);
    }

    private function upload(string $name, ?string $bytes = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'questionnaire-upload-');
        self::assertIsString($path);
        file_put_contents($path, $bytes ?? TestImages::jpeg());
        $this->uploads[] = $path;

        return new UploadedFile($path, $name, test: true);
    }

    /**
     * @return list<string> kind and name
     */
    private function stored(Invitation $invitation): array
    {
        return $this->connection->fetchFirstColumn("SELECT kind || ' ' || original_name FROM contribution_files WHERE invitation_id = ? ORDER BY original_name", [$invitation->id()]);
    }
}
