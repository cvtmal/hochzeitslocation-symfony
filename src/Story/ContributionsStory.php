<?php

declare(strict_types=1);

namespace App\Story;

use App\Contributions\ValueObject\Profession;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;
use Zenstruck\Foundry\Story;

/**
 * One invitation in each state, one locked and one expired (#95). The tokens are public on purpose: they open
 * /einladung/{token} for `make lighthouse` and `make validate-html`. `TOKEN` shows the start page, `STARTED_TOKEN`
 * continues at step 5 and `SUBMITTED_TOKEN` shows the thank-you page (#98). Opening them changes no state. Idempotent.
 */
final class ContributionsStory extends Story
{
    public const string TOKEN = 'demo-einladung-oeffentlich-und-kein-geheimn';
    public const string STARTED_TOKEN = 'demo-fragebogen-begonnen-oeffentlich-xxxxxx';
    public const string SUBMITTED_TOKEN = 'demo-fragebogen-abgeschickt-oeffentlich-xxx';

    public function __construct(
        private readonly VenueRepository $venues,
        private readonly Connection $connection,
    ) {
    }

    public function build(): void
    {
        if (false !== $this->connection->fetchOne('SELECT 1 FROM contribution_invitations WHERE token = ?', [self::TOKEN])) {
            return;
        }
        $venue = $this->venues->findOneBy(['status' => VenueStatus::Published], ['number' => 'ASC'])
            ?? throw new \LogicException('ContributionsStory needs a published venue: load DemoStory first.');

        InvitationFactory::createOne([
            'name' => 'Anna Muster',
            'email' => 'anna.muster@example.com',
            'profession' => Profession::DjMusic,
            'venue' => $venue,
        ]);
        InvitationFactory::new()->opened()->create(['name' => 'Beat Beispiel', 'token' => self::TOKEN]);
        QuestionnaireSubmissionFactory::new()
            ->answers(self::answers('Carla Muster', 'carla.muster@example.com', Profession::DjMusic), 5)
            ->create(['invitation' => InvitationFactory::new()->started()->create([
                'name' => 'Carla Muster',
                'profession' => Profession::DjMusic,
                'token' => self::STARTED_TOKEN,
            ])]);
        // Dario first chose DJ: that answer stays, and the back office names its profession.
        QuestionnaireSubmissionFactory::new()
            ->answers([
                ...self::answers('Dario Beispiel', 'dario.beispiel@example.com', Profession::Officiant),
                'dj_sound_system' => 'Die Hausanlage reicht für Reden, für die Party bringe ich meine eigene mit.',
                'ceremony_place' => 'Unter der grossen Linde im Garten.',
                'ceremony_acoustics_tech' => 'Ab 60 Gästen braucht es ein Mikrofon.',
                'ceremony_time_of_day' => 'Am späten Nachmittag, dann liegt der Garten im Schatten.',
                'links' => ['https://www.youtube.com/watch?v=demo'],
                'photo_credit' => 'Dario Beispiel',
                'media_rights' => true,
                'text_exclusivity' => true,
            ], 7)
            ->submitted()
            ->create(['invitation' => InvitationFactory::new()->submitted()->create([
                'name' => 'Dario Beispiel',
                'profession' => Profession::Officiant,
                'token' => self::SUBMITTED_TOKEN,
            ])]);
        InvitationFactory::new()->locked()->create(['name' => 'Elena Muster']);
        InvitationFactory::new()->expired()->create(['name' => 'Fabio Beispiel']);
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
}
