<?php

declare(strict_types=1);

namespace App\Story;

use App\Contributions\ValueObject\Profession;
use App\Factory\InvitationFactory;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;
use Zenstruck\Foundry\Story;

/**
 * One invitation in each state, one locked and one expired (#95). `TOKEN` is public on purpose: it opens
 * /einladung/{token} for `make lighthouse` and `make validate-html`. It belongs to the opened invitation, so a check
 * changes no state. Idempotent.
 */
final class ContributionsStory extends Story
{
    public const string TOKEN = 'demo-einladung-oeffentlich-und-kein-geheimn';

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
        InvitationFactory::new()->started()->create(['name' => 'Carla Muster', 'profession' => Profession::PhotoVideo]);
        InvitationFactory::new()->submitted()->create(['name' => 'Dario Beispiel', 'profession' => Profession::Officiant]);
        InvitationFactory::new()->locked()->create(['name' => 'Elena Muster']);
        InvitationFactory::new()->expired()->create(['name' => 'Fabio Beispiel']);
    }
}
