<?php

declare(strict_types=1);

namespace App\Story;

use App\Contributions\Entity\Invitation;
use App\Contributions\FileStore;
use App\Contributions\Repository\TopicRepository;
use App\Contributions\ValueObject\FileKind;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\Profession;
use App\Contributions\ValueObject\WritingMode;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\StoredFileFactory;
use App\Media\MediaPaths;
use App\Shared\Uid\EntityId;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;
use Zenstruck\Foundry\Story;

/**
 * One invitation in each state, one locked and one expired (#95), and two to a guide (#99, #103). The tokens are public on purpose: they open
 * /einladung/{token} for `make lighthouse` and `make validate-html`. `TOKEN` shows the start page, `STARTED_TOKEN`
 * continues at step 5 and has photos on steps 1 and 6, `SUBMITTED_TOKEN` shows the thank-you page (#98),
 * `GUIDE_TOKEN` continues a guide at step 2 (#103). Opening them changes no state. Idempotent.
 */
final class ContributionsStory extends Story
{
    public const string TOKEN = 'demo-einladung-oeffentlich-und-kein-geheimn';
    public const string STARTED_TOKEN = 'demo-fragebogen-begonnen-oeffentlich-xxxxxx';
    public const string SUBMITTED_TOKEN = 'demo-fragebogen-abgeschickt-oeffentlich-xxx';
    public const string GUIDE_TOKEN = 'demo-hochzeitstipp-begonnen-oeffentlich-xxx';

    public function __construct(
        private readonly VenueRepository $venues,
        private readonly TopicRepository $topics,
        private readonly Connection $connection,
        private readonly FileStore $store,
        private readonly MediaPaths $paths,
    ) {
    }

    public function build(): void
    {
        if (false !== $this->connection->fetchOne('SELECT 1 FROM contribution_invitations WHERE token = ?', [self::TOKEN])) {
            return;
        }
        $venue = $this->venues->findOneBy(['status' => VenueStatus::Published], ['number' => 'ASC'])
            ?? throw new \LogicException('ContributionsStory needs a published venue: load DemoStory first.');
        $topic = $this->topics->findOneBy(['topic' => 'Brautstrauss'])
            ?? throw new \LogicException('ContributionsStory needs the topic «Brautstrauss»: run the migrations first.');

        InvitationFactory::createOne([
            'name' => 'Anna Muster',
            'email' => 'anna.muster@example.com',
            'profession' => Profession::DjMusic,
            'venue' => $venue,
        ]);
        InvitationFactory::new()->opened()->create(['name' => 'Beat Beispiel', 'token' => self::TOKEN]);
        $carla = InvitationFactory::new()->started()->create([
            'name' => 'Carla Muster',
            'profession' => Profession::DjMusic,
            'token' => self::STARTED_TOKEN,
        ]);
        QuestionnaireSubmissionFactory::new()
            ->answers(self::answers('Carla Muster', 'carla.muster@example.com', Profession::DjMusic), 5)
            ->create(['invitation' => $carla]);
        $this->picture($carla, 1, 'Carla am Mischpult.jpg', FileKind::AuthorPhoto);
        $this->picture($carla, 2, 'Terrasse am Abend.jpg');
        $this->picture($carla, 3, 'Saal.jpg');
        $this->file($carla, __DIR__.'/demo-video.mp4', 'Rundgang.mp4', 'video/mp4', FileKind::Video);
        StoredFileFactory::new()->video(24 * 1024 * 1024, 8 * 1024 * 1024)->create(['invitation' => $carla, 'originalName' => 'Erster Tanz.mov']);
        $dario = InvitationFactory::new()->submitted()->create([
            'name' => 'Dario Beispiel',
            'profession' => Profession::Officiant,
            'token' => self::SUBMITTED_TOKEN,
        ]);
        // Dario first chose DJ: that answer stays, and the back office names its profession.
        QuestionnaireSubmissionFactory::new()
            ->answers([
                ...self::answers('Dario Beispiel', 'dario.beispiel@example.com', Profession::Officiant),
                'dj_sound_system' => 'Die Hausanlage reicht für Reden, für die Party bringe ich meine eigene mit.',
                'ceremony_place' => 'Unter der grossen Linde im Garten.',
                'ceremony_acoustics_tech' => 'Ab 60 Gästen braucht es ein Mikrofon.',
                'ceremony_time_of_day' => 'Am späten Nachmittag, dann liegt der Garten im Schatten.',
                'links' => ['https://vimeo.com/76979871'],
                'photo_credit' => 'Dario Beispiel',
                'media_rights' => true,
                'text_exclusivity' => true,
            ], 7)
            ->submitted()
            ->create(['invitation' => $dario]);
        $this->picture($dario, 4, 'Linde im Garten.jpg');
        $this->file($dario, __DIR__.'/demo-video.mp4', 'Trauung.mp4', 'video/mp4', FileKind::Video);
        // The first bytes of an iPhone's photo: recognised as HEIC, and nothing here can show it.
        $heic = (string) tempnam(sys_get_temp_dir(), 'demo-heic-');
        file_put_contents($heic, pack('N', 24)."ftypheic\0\0\0\0mif1heic");
        $this->file($dario, $heic, 'IMG_4711.HEIC', 'image/heic', FileKind::Photo);
        unlink($heic);
        // Hanna chose the venue from the list and has a portrait: one click makes her draft (#106).
        $hanna = InvitationFactory::new()->submitted()->create(['name' => 'Hanna Muster', 'profession' => Profession::PhotoVideo]);
        QuestionnaireSubmissionFactory::new()
            ->answers([
                ...self::answers('Hanna Muster', 'hanna.muster@example.com', Profession::PhotoVideo),
                'instagram' => '@hanna.muster.demo',
                'location' => ['text' => $venue->name(), 'venue' => $venue->id()],
                'photo_spots' => 'Die Treppe vor dem Eingang und der Steg am Wasser.',
                'photo_light' => 'Eine Stunde vor Sonnenuntergang ist das Licht im Garten am schönsten.',
                'media_rights' => true,
                'text_exclusivity' => true,
            ], 7)
            ->submitted()
            ->create(['invitation' => $hanna]);
        $this->picture($hanna, 5, 'Hanna.jpg', FileKind::AuthorPhoto);
        InvitationFactory::new()->locked()->create(['name' => 'Elena Muster']);
        InvitationFactory::new()->expired()->create(['name' => 'Fabio Beispiel']);
        InvitationFactory::createOne(['kind' => InvitationKind::Guide, 'name' => 'Gina Muster', 'topic' => $topic]);
        $hanna = InvitationFactory::new()->started()->create([
            'kind' => InvitationKind::Guide,
            'name' => 'Hanna Beispiel',
            'topic' => $topic,
            'token' => self::GUIDE_TOKEN,
        ]);
        QuestionnaireSubmissionFactory::new()
            ->answers(self::guideAnswers($topic->questions()), 2)
            ->create(['invitation' => $hanna]);
    }

    /**
     * @param int<1, 30> $original
     */
    private function picture(Invitation $invitation, int $original, string $name, FileKind $kind = FileKind::Photo): void
    {
        $this->file($invitation, $this->paths->original(DemoMedia::originalPath($original)), $name, 'image/jpeg', $kind);
    }

    /**
     * Not through `StoreFiles`, which refuses a questionnaire that was sent.
     */
    private function file(Invitation $invitation, string $source, string $name, string $mimeType, FileKind $kind): void
    {
        $id = EntityId::generate();
        $storedName = $id.'.'.(FileStore::EXTENSIONS + FileStore::VIDEO_EXTENSIONS)[$mimeType];
        $this->store->put($invitation->id(), $storedName, $source, $mimeType);
        StoredFileFactory::createOne([
            'id' => $id,
            'invitation' => $invitation,
            'kind' => $kind,
            'originalName' => $name,
            'storedName' => $storedName,
            'size' => (int) filesize($source),
            'mimeType' => $mimeType,
        ]);
    }

    /**
     * Steps 1 to 4, in the stored form.
     *
     * @return array<string, mixed>
     */
    private static function answers(string $name, string $email, Profession $profession): array
    {
        return [
            'full_name' => $name,
            'company' => 'Muster Events',
            'email' => $email,
            'website' => 'www.example.com',
            'profession' => $profession->value,
            'portrait' => 'Seit zehn Jahren begleite ich Hochzeiten in der ganzen Schweiz.',
            'location' => ['text' => 'Schloss Beispiel, Musterwil', 'venue' => null],
            'assignment_count' => 'etwa 12',
            'why_special' => "Der Blick über den See.\nUnd das Team vor Ort.",
            'suited_for' => 'Paare, die drinnen und draussen feiern möchten.',
            'where_each_part' => 'Trauung im Garten, Apéro auf der Terrasse, Fest im Saal.',
            'rain_plan' => 'Der Saal ist gross genug für alles.',
            'top_tips' => 'Plant für den Apéro genug Zeit ein.',
        ];
    }

    /**
     * Step 1 and a part of step 2, in the stored form.
     *
     * @param list<string> $questions
     *
     * @return array<string, mixed>
     */
    private static function guideAnswers(array $questions): array
    {
        return [
            'full_name' => 'Hanna Beispiel',
            'company' => 'Blumen Beispiel',
            'email' => 'hanna.beispiel@example.com',
            'profession' => Profession::Other->value,
            'profession_other' => 'Floristin',
            'portrait' => 'Seit acht Jahren binde ich Sträusse für Hochzeiten in der ganzen Schweiz.',
            'questions' => $questions,
            'writing' => WritingMode::Questions->value,
            'question_1' => 'Zu einem schmalen Kleid passt ein lockerer, länglicher Strauss. Zu einem weiten Kleid passt ein runder.',
            'question_2' => 'Im Mai Pfingstrosen, im Sommer Rosen und Dahlien, im Winter Amaryllis.',
            'question_3' => 'Rosen und Nelken halten gut. Hortensien brauchen Wasser.',
            'free_text' => 'Der Brautstrauss begleitet dich den ganzen Tag. Er darf zu dir passen und muss gut in der Hand liegen.',
            'tip_1' => 'Bring ein Foto deines Kleides zum ersten Gespräch mit.',
        ];
    }
}
