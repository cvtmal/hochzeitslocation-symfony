<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\Form\ChangedFields;
use App\Cms\Form\VenueAddressData;
use App\Cms\Form\VenueCardData;
use App\Cms\ReadModel\VenueEdit;
use App\Cms\ReadModel\VenueEditQuery;
use App\Cms\ValueObject\VenueCardSaveOutcome;
use App\Portal\Command\RememberEntryScreen;
use App\Portal\Command\SaveEntryDraft;
use App\Portal\ReadModel\EntryDraftView;
use App\Portal\ValueObject\EntryScreen;
use App\Venues\CapacityRange;
use App\Venues\Exception\StaleEdit;
use App\Venues\Exception\UnresolvedTown;
use App\Venues\Exception\VenueNotFound;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\TownResolver;
use App\Venues\ValueObject\TownText;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Saves one handled screen of the entry flow (#97), into the draft or into the location. A refusal lands on the form,
 * at its field, and the caller renders the form again.
 *
 * A draft has no handler that would check the town and the guest numbers before the chapter ends, so both rules run
 * here, where the field still is on the page.
 */
final readonly class EntrySaver
{
    /** Stands in for a «Höchstens» not given yet: the largest number the field takes. */
    private const int NO_MAXIMUM = 50000;

    public function __construct(
        private MessageBusInterface $commandBus,
        private VenueEditQuery $edits,
        private TownResolver $towns,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param FormInterface<covariant EntryDraftData> $form   the handled form
     * @param EntryScreen                             $resume the screen the entry goes on with
     *
     * @return bool false: the form carries the errors and nothing is saved
     *
     * @throws HandlerFailedException around an `EntryDraftNotFound` when the draft went away since it was read
     */
    public function intoDraft(FormInterface $form, EntryDraftView $draft, string $portalUserId, EntryScreen $resume): bool
    {
        if (!$form->isSubmitted() || !$form->isValid()) {
            return false;
        }

        $data = $form->getData();
        \assert($data instanceof EntryDraftData);

        try {
            $this->check($data);
        } catch (VenueRuleViolation $violation) {
            $this->refuse($form, $violation);

            return false;
        }

        $this->commandBus->dispatch(new SaveEntryDraft($draft->id, $portalUserId, $data->answers(), $resume));

        return true;
    }

    /**
     * Only a card the screen changed is saved. A refusal leaves the cards before it saved, as on the editor page.
     *
     * @param FormInterface<covariant EntryScreenData> $form   the handled form
     * @param VenueEdit                                $edit   what the form was filled from
     * @param EntryScreen|null                         $resume the screen the entry goes on with
     *
     * @throws NotFoundHttpException when the location went away during the save
     */
    public function intoVenue(FormInterface $form, VenueEdit $edit, ?EntryScreen $resume): VenueCardSaveOutcome
    {
        if (!$form->isSubmitted() || !$form->isValid()) {
            return VenueCardSaveOutcome::Invalid;
        }

        $data = $form->getData();
        \assert($data instanceof EntryScreenData);
        $number = $edit->header->number;

        $saved = false;
        foreach ($data->cards($edit) as $card) {
            $changed = ChangedFields::between($card::from($edit), $card);
            if ([] === $changed && !($card instanceof VenueAddressData && $card->useTownCentre)) {
                continue;
            }

            if ($saved) {
                $this->renewToken($card, $number);
            }

            try {
                $this->commandBus->dispatch($card->toCommand($number, $edit, $changed));
            } catch (HandlerFailedException $failure) {
                if ([] !== $failure->getWrappedExceptions(VenueNotFound::class)) {
                    throw new NotFoundHttpException('Not Found');
                }
                if ([] !== $failure->getWrappedExceptions(StaleEdit::class)) {
                    $form->addError(new FormError($this->translator->trans('error.stale', [], 'cms')));

                    return VenueCardSaveOutcome::Stale;
                }
                $this->refuse($form, VenueRuleViolation::unwrap($failure));

                return VenueCardSaveOutcome::Invalid;
            }
            $saved = true;
        }

        $this->commandBus->dispatch(new RememberEntryScreen($number, $resume));

        return VenueCardSaveOutcome::Saved;
    }

    /**
     * @throws VenueRuleViolation
     */
    private function check(EntryDraftData $data): void
    {
        if ($data instanceof EntryGuestsData) {
            CapacityRange::check($data->capacityMin, $data->capacityIdealMin, $data->capacityIdealMax, $data->capacityMax ?? self::NO_MAXIMUM);
        }
        if ($data instanceof EntryAddressData && null !== $data->town) {
            $this->checkTown($data->town, $data->canton?->value);
        }
    }

    /**
     * The same order as `RelocateVenueHandler`: the canton is asked only when the town alone is ambiguous.
     *
     * @throws VenueRuleViolation
     */
    private function checkTown(string $town, ?string $cantonCode): void
    {
        $text = TownText::parse($town) ?? throw VenueRuleViolation::unknownTown();

        try {
            $this->towns->resolve($text->zip, $text->name, null);
        } catch (UnresolvedTown $unresolved) {
            if (!$unresolved->isAmbiguous()) {
                throw VenueRuleViolation::unknownTown();
            }

            try {
                $this->towns->resolve($text->zip, $text->name, $cantonCode);
            } catch (UnresolvedTown) {
                throw VenueRuleViolation::ambiguousTown();
            }
        }
    }

    /**
     * The slug comes from the name, so its refusal stands there.
     *
     * @param FormInterface<covariant EntryScreenData> $form
     */
    private function refuse(FormInterface $form, VenueRuleViolation $violation): void
    {
        $data = $form->getData();
        if ($data instanceof EntryAddressData && VenueRuleViolation::ambiguousTown()->translationKey() === $violation->translationKey()) {
            $data->askCanton = true;
        }

        $field = 'slug' === $violation->field ? 'name' : $violation->field;
        $target = null !== $field && $form->has($field) ? $form->get($field) : $form;
        $target->addError(new FormError($this->translator->trans($violation->translationKey(), $violation->parameters, 'cms')));
    }

    private function renewToken(VenueCardData $card, int $number): void
    {
        $fresh = $this->edits->find($number) ?? throw new NotFoundHttpException('Not Found');
        if (property_exists($card, 'loadedAt')) {
            $card->loadedAt = $fresh->loadedAt;
        }
    }
}
