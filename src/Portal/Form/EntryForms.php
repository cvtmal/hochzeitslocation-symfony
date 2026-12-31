<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Portal\ReadModel\EntryDraftView;
use App\Portal\ValueObject\EntryScreen;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Builds the form of one entry screen (#97), filled from the draft or from the location. A screen built later adds one
 * line to `forVenue()`. The form's id is fixed, because the buttons stand outside the form and name it.
 */
final readonly class EntryForms
{
    private const string NAME = 'entry';
    private const string ID = 'entry-form';

    public function __construct(
        private FormFactoryInterface $forms,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @return FormInterface<mixed>
     */
    public function forDraft(EntryScreen $screen, EntryDraftView $draft): FormInterface
    {
        [$data, $type] = match ($screen) {
            EntryScreen::Kind => [EntryKindData::fromAnswers($draft->answers), EntryKindType::class],
            EntryScreen::Setting => [EntrySettingData::fromAnswers($draft->answers), EntrySettingType::class],
            EntryScreen::Address => [EntryAddressData::fromAnswers($draft->answers), EntryAddressType::class],
            EntryScreen::Guests => [EntryGuestsData::fromAnswers($draft->answers), EntryGuestsType::class],
            default => throw new \LogicException(\sprintf('A draft has no screen "%s".', $screen->value)),
        };

        return $this->form($type, $data, $this->urls->generate('portal_entry_draft_screen', ['draft' => $draft->id, 'screen' => $screen->value]));
    }

    /**
     * @return FormInterface<mixed>
     */
    public function forVenue(EntryScreen $screen, VenueEdit $edit): FormInterface
    {
        [$data, $type] = match ($screen) {
            EntryScreen::Kind => [EntryKindData::fromVenue($edit), EntryKindType::class],
            EntryScreen::Setting => [EntrySettingData::fromVenue($edit), EntrySettingType::class],
            EntryScreen::Address => [EntryAddressData::fromVenue($edit), EntryAddressType::class],
            EntryScreen::Guests => [EntryGuestsData::fromVenue($edit), EntryGuestsType::class],
            default => throw new \LogicException(\sprintf('The screen "%s" is not built.', $screen->value)),
        };

        return $this->form($type, $data, $this->urls->generate('portal_entry_screen', ['number' => $edit->number(), 'screen' => $screen->value]));
    }

    /**
     * @param class-string<FormTypeInterface<mixed>> $type
     *
     * @return FormInterface<mixed>
     */
    private function form(string $type, EntryScreenData $data, string $action): FormInterface
    {
        return $this->forms->createNamed(self::NAME, $type, $data, ['action' => $action, 'attr' => ['id' => self::ID, 'novalidate' => 'novalidate']]);
    }
}
