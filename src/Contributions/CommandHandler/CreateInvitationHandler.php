<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\CreateInvitation;
use App\Contributions\Entity\Invitation;
use App\Contributions\Exception\InvitationVenueNotFound;
use App\Contributions\Exception\TopicNotFound;
use App\Contributions\Repository\InvitationRepository;
use App\Contributions\Repository\TopicRepository;
use App\Contributions\ValueObject\InvitationToken;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Entity\Venue;
use App\Venues\Repository\VenueRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

final class CreateInvitationHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly VenueRepository $venues,
        private readonly TopicRepository $topics,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @throws InvitationVenueNotFound
     * @throws TopicNotFound
     */
    public function __invoke(CreateInvitation $command): void
    {
        $this->invitations->save(Invitation::create(
            $command->id,
            $command->kind,
            InvitationToken::generate(),
            trim($command->name),
            self::textOrNull($command->email),
            $command->profession,
            null === $command->venueId ? null : $this->venue($command->venueId),
            null === $command->topicId ? null : $this->topics->get($command->topicId),
            self::textOrNull($command->note),
            $this->clock->now(),
        ));
    }

    private function venue(string $id): Venue
    {
        $venue = Uuid::isValid($id) ? $this->venues->find($id) : null;

        return $venue ?? throw InvitationVenueNotFound::forId($id);
    }

    private static function textOrNull(?string $text): ?string
    {
        $text = trim($text ?? '');

        return '' === $text ? null : $text;
    }
}
