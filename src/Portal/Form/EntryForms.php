<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Portal\ReadModel\EntryDraftView;
use App\Portal\ValueObject\EntryScreen;
use App\Portal\ValueObject\PackageOrder;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\TermGroup;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Builds the form of one entry screen (#97), filled from the draft or from the location. The form's id is
 * fixed, because the buttons stand outside the form and name it.
 */
final readonly class EntryForms
{
    private const string NAME = 'entry';
    private const string ID = 'entry-form';

    /** The term groups of each chip screen, in the order of the page. */
    public const array TERM_GROUPS = [
        EntryScreen::Ceremony->value => [TermGroup::Ceremony],
        EntryScreen::Features->value => [TermGroup::Amenity, TermGroup::Surroundings, TermGroup::Technology, TermGroup::Infrastructure],
        EntryScreen::Food->value => [TermGroup::Dining],
        EntryScreen::Style->value => [TermGroup::Style],
    ];

    public function __construct(
        private FormFactoryInterface $forms,
        private UrlGeneratorInterface $urls,
        private EntryTextProposal $proposal,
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
     * @param string $accountEmail what the inquiry address starts with while the location has none
     *
     * @return FormInterface<mixed>
     */
    public function forVenue(EntryScreen $screen, VenueEdit $edit, string $accountEmail): FormInterface
    {
        [$data, $type] = match ($screen) {
            EntryScreen::Kind => [EntryKindData::fromVenue($edit), EntryKindType::class],
            EntryScreen::Setting => [EntrySettingData::fromVenue($edit), EntrySettingType::class],
            EntryScreen::Address => [EntryAddressData::fromVenue($edit), EntryAddressType::class],
            EntryScreen::Guests => [EntryGuestsData::fromVenue($edit), EntryGuestsType::class],
            EntryScreen::Ceremony => [EntryTermsData::fromVenue($edit), EntryTermsType::class],
            EntryScreen::Features => [EntryTermsData::fromVenue($edit), EntryTermsType::class],
            EntryScreen::Food => [EntryTermsData::fromVenue($edit), EntryTermsType::class],
            EntryScreen::Photos => [EntryPhotosData::fromVenue($edit), FormType::class],
            EntryScreen::Style => [EntryTermsData::fromVenue($edit), EntryTermsType::class],
            EntryScreen::Text => [$this->text($edit), EntryTextType::class],
            EntryScreen::Contact => [self::contact($edit, $accountEmail), EntryContactType::class],
            default => throw new \LogicException(\sprintf('The screen "%s" has a form of its own.', $screen->value)),
        };

        $groups = self::TERM_GROUPS[$screen->value] ?? null;

        return $this->form(
            $type,
            $data,
            $this->urls->generate('portal_entry_screen', ['number' => $edit->number(), 'screen' => $screen->value]),
            null === $groups ? [] : ['groups' => $groups],
        );
    }

    /**
     * @param Package|null $selected the package that is ticked when the page opens
     *
     * @return FormInterface<mixed>
     */
    public function package(VenueEdit $edit, ?Package $selected): FormInterface
    {
        return $this->form(
            EntryPackageType::class,
            new EntryPackageData($selected),
            $this->urls->generate('portal_entry_screen', ['number' => $edit->number(), 'screen' => EntryScreen::Package->value]),
        );
    }

    /**
     * @return FormInterface<mixed>
     */
    public function submission(VenueEdit $edit, PackageOrder $order): FormInterface
    {
        $orders = null !== $order->package;
        $data = $orders ? SubmitLocationData::fromVenue($edit) : new SubmitLocationData();
        $data->amount = (string) ($order->amountRappen ?? 0);

        return $this->form(
            SubmitLocationType::class,
            $data,
            $this->urls->generate('portal_entry_screen', ['number' => $edit->number(), 'screen' => EntryScreen::Overview->value]),
            ['order' => $orders],
        );
    }

    /**
     * The proposal only fills the page: what the manager sends replaces it, an emptied field included.
     */
    private function text(VenueEdit $edit): EntryTextData
    {
        $data = EntryTextData::fromVenue($edit);
        if ('' === trim($data->summary ?? '')) {
            $data->summary = $this->proposal->forVenue($edit);
        }

        return $data;
    }

    private static function contact(VenueEdit $edit, string $accountEmail): EntryContactData
    {
        $data = EntryContactData::fromVenue($edit);
        $data->inquiryEmail ??= $accountEmail;

        return $data;
    }

    /**
     * @param class-string<FormTypeInterface> $type
     * @param array<string, mixed>            $options
     *
     * @return FormInterface<mixed>
     */
    private function form(string $type, object $data, string $action, array $options = []): FormInterface
    {
        return $this->forms->createNamed(self::NAME, $type, $data, ['action' => $action, 'attr' => ['id' => self::ID, 'novalidate' => 'novalidate']] + $options);
    }
}
