<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\DeleteTopic;
use App\Contributions\Exception\TopicHasInvitations;
use App\Contributions\Exception\TopicNotFound;
use App\Contributions\Repository\InvitationRepository;
use App\Contributions\Repository\TopicRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * `fk_contribution_invitations_topic_id` would refuse a topic with invitations too, but as a 500.
 */
final class DeleteTopicHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly TopicRepository $topics,
        private readonly InvitationRepository $invitations,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @throws TopicNotFound
     * @throws TopicHasInvitations
     */
    public function __invoke(DeleteTopic $command): void
    {
        $topic = $this->topics->get($command->id);
        if ($this->invitations->existsForTopic($topic->id())) {
            throw TopicHasInvitations::forTopic($topic->id());
        }

        $this->em->remove($topic);
    }
}
