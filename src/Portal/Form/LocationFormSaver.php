<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\Form\VenueCardSaver;
use App\Cms\Form\VenueRegionsData;
use App\Cms\ReadModel\VenueEdit;
use App\Cms\ReadModel\VenueEditQuery;
use App\Cms\ValueObject\VenueCardSaveOutcome;
use App\Portal\ValueObject\LocationCard;
use App\Portal\ValueObject\LocationSaveResult;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Saves the manager's one-form page (#86, R-44): every card the request touched, each through its own `Venues`
 * command and staff's `VenueCardSaver`.
 *
 * - Touched (P-2) is `VenueCardSaver::isTouched()` on a submitted card. An untouched card is never judged, so stored
 *   data that would not validate any more blocks nothing.
 * - Validation first (P-3): when a touched card is invalid, nothing is dispatched.
 * - Then page order, stop at the first refusal (P-4). The diff baseline stays the `VenueEdit` the forms were built
 *   from; after a saved card the next one takes the fresh stale token, and the Regionen card the fresh primary and
 *   lock, because a relocation in the same save may have dropped a locked primary. A refusal leaves the saved cards
 *   saved (no outer transaction, D3).
 */
final readonly class LocationFormSaver
{
    public function __construct(
        private VenueCardSaver $saver,
        private VenueEditQuery $edits,
    ) {
    }

    /**
     * @param array<string, FormInterface<mixed>> $forms the handled card forms, keyed by the card's value
     *
     * @throws NotFoundHttpException when the venue went away during the save
     */
    public function save(array $forms, int $number, VenueEdit $edit): LocationSaveResult
    {
        $touched = [];
        foreach (LocationCard::cases() as $card) {
            $form = $forms[$card->value] ?? null;
            if (null !== $form && $form->isSubmitted() && $this->saver->isTouched($form, $edit)) {
                $touched[] = $card;
            }
        }

        $invalid = array_values(array_filter($touched, static fn (LocationCard $card): bool => !$forms[$card->value]->isValid()));
        if ([] !== $invalid) {
            $valid = array_values(array_filter($touched, static fn (LocationCard $card): bool => !\in_array($card, $invalid, true)));

            return new LocationSaveResult([], $invalid, $valid);
        }

        $saved = [];
        foreach ($touched as $index => $card) {
            $form = $forms[$card->value];
            if ([] !== $saved) {
                $this->catchUp($form, $number);
            }

            $outcome = $this->saver->save($form, $number, $edit);
            if (VenueCardSaveOutcome::Saved === $outcome) {
                $saved[] = $card;
                continue;
            }
            if (VenueCardSaveOutcome::Unchanged === $outcome) {
                continue;
            }

            return new LocationSaveResult($saved, [$card], \array_slice($touched, $index + 1), VenueCardSaveOutcome::Stale === $outcome);
        }

        return new LocationSaveResult($saved, []);
    }

    /**
     * Gives a card the state an earlier card of the same save left behind: the fresh stale token and, for the
     * Regionen card, the primary and its lock as they are now.
     *
     * @param FormInterface<mixed> $form
     */
    private function catchUp(FormInterface $form, int $number): void
    {
        $fresh = $this->edits->find($number) ?? throw new NotFoundHttpException('Not Found');
        $data = $form->getData();
        if (\is_object($data) && property_exists($data, 'loadedAt')) {
            $data->loadedAt = $fresh->loadedAt;
        }
        if ($data instanceof VenueRegionsData) {
            $now = VenueRegionsData::from($fresh);
            $data->primary = $now->primary;
            $data->primaryLocked = $now->primaryLocked;
        }
    }
}
