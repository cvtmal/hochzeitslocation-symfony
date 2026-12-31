<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Admin\Form\ConfirmActionType;
use App\Cms\ReadModel\VenueEdit;
use App\Portal\ValueObject\LocationCard;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Builds the manager's card forms, as `VenueEditorForms` builds staff's: named, so the cards share one page, and
 * started from `VenueCardData::from()`. Since #86 the page is one form around every card (`portal_location_save`),
 * so a card form has no action of its own.
 */
final class LocationForms
{
    public function __construct(
        private readonly FormFactoryInterface $forms,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function form(LocationCard $card, VenueEdit $edit): FormInterface
    {
        $options = ['venue' => $edit];
        if (LocationCard::Address === $card) {
            $options['town_lookup_url'] = $this->urls->generate('portal_api_towns');
            // #85 (R-45, R-47): no canton select, lat/lng hidden for the pin map.
            $options['staff'] = false;
        }
        if (LocationCard::Regions === $card) {
            // #86 (S20): the stated regions only; the primary and its lock stay with staff.
            $options['staff'] = false;
        }

        if (LocationCard::Texts === $card) {
            // #89 (R-60): no meta description; the stored one survives a save.
            $options['staff'] = false;
        }

        return $this->forms->createNamed($card->formName(), $card->formType(), $card->dataClass()::from($edit), $options);
    }

    /**
     * The header's "Offline nehmen" button with its CSRF token. `cms_venue_action_form()` knows `admin_*` routes only.
     */
    public function offlineForm(int $number): FormInterface
    {
        return $this->forms->createNamed('offline', ConfirmActionType::class, null, [
            'action' => $this->urls->generate('portal_location_offline', ['number' => $number]),
        ]);
    }

    /**
     * Every card's form, bound to the request (#86): the page posts all cards in one form. A card whose name is not
     * in the request stays unsubmitted, which the saver skips.
     *
     * @return array<string, FormInterface<mixed>> keyed by the card's value, in page order
     */
    public function bindAll(VenueEdit $edit, Request $request): array
    {
        $forms = [];
        foreach (LocationCard::cases() as $card) {
            $form = $this->form($card, $edit);
            $form->handleRequest($request);
            $forms[$card->value] = $form;
        }

        return $forms;
    }

    /**
     * Every card's view, keyed by the card's value; a card in `$bound` re-renders that form with its errors and
     * submitted values, the others start fresh from `$edit`.
     *
     * @param array<string, FormInterface<mixed>> $bound keyed by the card's value
     *
     * @return array<string, FormView>
     */
    public function views(VenueEdit $edit, array $bound = []): array
    {
        $views = [];
        foreach (LocationCard::cases() as $card) {
            $views[$card->value] = ($bound[$card->value] ?? $this->form($card, $edit))->createView();
        }

        return $views;
    }
}
