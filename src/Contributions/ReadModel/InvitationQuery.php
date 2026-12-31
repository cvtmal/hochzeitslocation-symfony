<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\InvitationToken;
use App\Contributions\ValueObject\Profession;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;

final class InvitationQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * Null also for an id that is no UUID.
     */
    public function byId(string $id, \DateTimeImmutable $now): ?InvitationDetail
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT i.id, i.kind, i.name, i.email, i.profession, v.name AS venue_name, i.topic_id, t.topic, i.note, i.state, i.token,
                       i.locked_at IS NOT NULL AS locked, i.expires_at <= :now AS expired,
                       i.expires_at, i.last_activity_at, i.created_at
                FROM contribution_invitations i
                LEFT JOIN venues v ON v.id = i.venue_id
                LEFT JOIN contribution_topics t ON t.id = i.topic_id
                WHERE i.id = :id
                SQL,
            ['id' => $id, 'now' => $now],
            ['now' => Types::DATETIMETZ_IMMUTABLE],
        );

        return false === $row ? null : new InvitationDetail(
            (string) $row['id'],
            InvitationKind::from((string) $row['kind']),
            (string) $row['name'],
            null === $row['email'] ? null : (string) $row['email'],
            null === $row['profession'] ? null : Profession::from((string) $row['profession']),
            null === $row['venue_name'] ? null : (string) $row['venue_name'],
            null === $row['topic_id'] ? null : (string) $row['topic_id'],
            null === $row['topic'] ? null : (string) $row['topic'],
            null === $row['note'] ? null : (string) $row['note'],
            InvitationState::from((string) $row['state']),
            (string) $row['token'],
            (bool) $row['locked'],
            (bool) $row['expired'],
            new \DateTimeImmutable((string) $row['expires_at']),
            null === $row['last_activity_at'] ? null : new \DateTimeImmutable((string) $row['last_activity_at']),
            new \DateTimeImmutable((string) $row['created_at']),
        );
    }

    /**
     * The same null for a malformed, an unknown, a locked and an expired token, so that a caller cannot tell them
     * apart (S30).
     */
    public function byToken(string $token, \DateTimeImmutable $now): ?UsableInvitation
    {
        if (!InvitationToken::isValid($token)) {
            return null;
        }

        $label = VenueChoiceQuery::LABEL;
        $row = $this->connection->fetchAssociative(
            <<<SQL
                SELECT i.id, i.kind, i.name, i.state, i.profession, i.venue_id, {$label} AS venue_label,
                       t.topic, t.working_title, t.questions
                FROM contribution_invitations i
                LEFT JOIN venues v ON v.id = i.venue_id
                LEFT JOIN towns tw ON tw.id = v.town_id
                LEFT JOIN contribution_topics t ON t.id = i.topic_id
                WHERE i.token = :token AND i.locked_at IS NULL AND i.expires_at > :now
                SQL,
            ['token' => $token, 'now' => $now],
            ['now' => Types::DATETIMETZ_IMMUTABLE],
        );

        if (false === $row) {
            return null;
        }

        /** @var list<string> $questions */
        $questions = null === $row['questions'] ? [] : json_decode((string) $row['questions'], true, flags: \JSON_THROW_ON_ERROR);

        return new UsableInvitation(
            (string) $row['id'],
            InvitationKind::from((string) $row['kind']),
            (string) $row['name'],
            InvitationState::from((string) $row['state']),
            null === $row['profession'] ? null : Profession::from((string) $row['profession']),
            null === $row['venue_id'] ? null : (string) $row['venue_id'],
            null === $row['venue_label'] ? null : (string) $row['venue_label'],
            null === $row['topic'] ? null : (string) $row['topic'],
            null === $row['working_title'] ? null : (string) $row['working_title'],
            $questions,
        );
    }

    /**
     * The name of the venue chosen in the form. Null for an unknown id and for one that is no UUID.
     */
    public function venueName(string $id): ?string
    {
        $name = Uuid::isValid($id) ? $this->connection->fetchOne('SELECT name FROM venues WHERE id = :id', ['id' => $id]) : false;

        return false === $name ? null : (string) $name;
    }
}
