<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Cms\ValueObject\VenueCardSaveOutcome;
use App\Venues\Command\ChangeVenuePackage;
use App\Venues\Event\VenueEvents;
use App\Venues\Exception\StaleEdit;
use App\Venues\Exception\VenueNotFound;
use App\Venues\Exception\VenueRuleViolation;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Saves one handled venue card form (D11): input equal to what was loaded dispatches nothing, so an idle
 * click leaves no audit row and no `cms_edited_at`. A stale save or a handler's refusal lands on the form,
 * which the caller re-renders by the outcome.
 *
 * The card "Paket" (#65, G15): when `ChangeVenuePackage` answers true, the package changed to a paid one, and
 * `PaidPackageSet` goes out here, after the bus's commit, because the handler cannot run code after its own.
 */
final readonly class VenueCardSaver
{
    public function __construct(
        private MessageBusInterface $commandBus,
        private TranslatorInterface $translator,
        private VenueEvents $events,
    ) {
    }

    /**
     * @param FormInterface<mixed> $form the handled form
     *
     * @throws NotFoundHttpException when the venue went away during the save
     */
    public function save(FormInterface $form, int $number, VenueEdit $edit): VenueCardSaveOutcome
    {
        if (!$form->isSubmitted() || !$form->isValid()) {
            return VenueCardSaveOutcome::Invalid;
        }

        $data = $form->getData();
        \assert($data instanceof VenueCardData);
        $changed = ChangedFields::between($data::from($edit), $data);

        if ([] === $changed && !($data instanceof VenueAddressData && $data->useTownCentre)) {
            return VenueCardSaveOutcome::Unchanged;
        }

        $command = $data->toCommand($number, $edit, $changed);
        try {
            $envelope = $this->commandBus->dispatch($command);
        } catch (HandlerFailedException $failure) {
            if ([] !== $failure->getWrappedExceptions(VenueNotFound::class)) {
                throw new NotFoundHttpException('Not Found');
            }
            if ([] !== $failure->getWrappedExceptions(StaleEdit::class)) {
                $form->addError(new FormError($this->translator->trans('error.stale', [], 'cms')));

                return VenueCardSaveOutcome::Stale;
            }

            $violation = VenueRuleViolation::unwrap($failure);
            $target = null !== $violation->field && $form->has($violation->field) ? $form->get($violation->field) : $form;
            $target->addError(new FormError($this->translator->trans($violation->translationKey(), $violation->parameters, 'cms')));

            return VenueCardSaveOutcome::Invalid;
        }

        if ($command instanceof ChangeVenuePackage && true === $envelope->last(HandledStamp::class)?->getResult()) {
            $this->events->paidPackageSet($edit->header->id, $command->package);
        }

        return VenueCardSaveOutcome::Saved;
    }
}
