<?php

declare(strict_types=1);

namespace App\Portal;

use App\Cms\ReadModel\VenueEdit;
use App\Portal\Command\SubmitLocation;
use App\Portal\Event\LocationSubmitted;
use App\Portal\Event\PortalEvents;
use App\Portal\Mailer\PortalMailer;
use App\Portal\ReadModel\PortalProfileQuery;
use App\Portal\Security\PortalIdentity;
use App\Venues\Exception\VenueRuleViolation;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * Hands a location over to the review: the command, and after its commit both mails and `LocationSubmitted`, so a mail
 * cannot undo the submit. A location that is in review already sends nothing again.
 */
final readonly class LocationSubmission
{
    public function __construct(
        private MessageBusInterface $commandBus,
        private PortalProfileQuery $profiles,
        private PortalMailer $mailer,
        private PortalEvents $events,
    ) {
    }

    /**
     * @throws VenueRuleViolation when a fact is missing that publishing needs
     */
    public function submit(VenueEdit $edit, PortalIdentity $identity): void
    {
        try {
            $started = $this->commandBus->dispatch(new SubmitLocation($identity->id(), $edit->number()))->last(HandledStamp::class)?->getResult();
        } catch (HandlerFailedException $failure) {
            throw VenueRuleViolation::unwrap($failure);
        }

        if (true === $started) {
            $this->announce($edit, $identity);
        }
    }

    /**
     * `PortalMailer` swallows a failed send; `finally` publishes the submit also on an unexpected mail error.
     */
    private function announce(VenueEdit $edit, PortalIdentity $identity): void
    {
        $profile = $this->profiles->find($identity->id()) ?? throw new \LogicException('A signed-in manager has a profile.');
        $name = $edit->header->name;

        try {
            $this->mailer->sendLocationSubmitted($profile->email, $profile->firstName, $name);
            $this->mailer->sendLocationNotice($name, $profile->firstName.' '.$profile->lastName, $profile->email);
        } finally {
            $this->events->locationSubmitted(new LocationSubmitted($edit->header->id, $name, $profile->email, $profile->firstName, $profile->lastName, $profile->phone));
        }
    }
}
