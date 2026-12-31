<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\Form\ChangedFields;
use App\Cms\Form\CreateVenueData;
use App\Cms\Form\CreateVenueType;
use App\Cms\Form\VenueAddressData;
use App\Cms\Form\VenueCardSaver;
use App\Cms\Form\VenueFilterData;
use App\Cms\Form\VenueFilterType;
use App\Cms\Form\VenuePricesData;
use App\Cms\Form\VenueRegionsData;
use App\Cms\Form\VenueRegionsType;
use App\Cms\Form\VenueTermsData;
use App\Cms\Form\VenueWeddingData;
use App\Cms\ReadModel\VenueEdit;
use App\Cms\ReadModel\VenueEditQuery;
use App\Cms\ReadModel\VenueHeaderQuery;
use App\Cms\ReadModel\VenueListFilter;
use App\Cms\ValueObject\VenueCard;
use App\Cms\ValueObject\VenueCardSaveOutcome;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Integration\Search\ListingQueryTest;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\ChangeVenueBasics;
use App\Venues\Command\ChangeVenueBilling;
use App\Venues\Command\ChangeVenueContact;
use App\Venues\Command\ChangeVenueFaqEntries;
use App\Venues\Command\ChangeVenueGooglePlace;
use App\Venues\Command\ChangeVenueOffer;
use App\Venues\Command\ChangeVenuePackage;
use App\Venues\Command\ChangeVenuePartners;
use App\Venues\Command\ChangeVenuePrices;
use App\Venues\Command\ChangeVenueStory;
use App\Venues\Command\ChangeVenueTerms;
use App\Venues\Command\ChangeVenueTexts;
use App\Venues\Command\ChangeVenueWeddingFacts;
use App\Venues\Command\ChangeVenueWeddingPackages;
use App\Venues\Command\CreateVenue;
use App\Venues\Command\RelocateVenue;
use App\Venues\CommandHandler\ChangeVenueTermsHandler;
use App\Venues\CommandHandler\ChangeVenueWeddingFactsHandler;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\ContactSalutation;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Zenstruck\Foundry\Test\Factories;

/**
 * The editor's card forms through the real form factory, under an `/admin` request so the back office's
 * text rule applies: every card round-trips what it loaded unchanged (D11, P5), and each card's own rules.
 * The screens (Phase 8) test the same forms over HTTP.
 */
final class VenueCardFormsTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;

    private EntityManagerInterface $em;
    private Connection $connection;
    private VenueEditQuery $query;
    private FormFactoryInterface $forms;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
        $this->query = new VenueEditQuery($this->connection, new VenueHeaderQuery($this->connection, ListingQueryTest::enabledLocale()));
        $forms = self::getContainer()->get(FormFactoryInterface::class);
        self::assertInstanceOf(FormFactoryInterface::class, $forms);
        $this->forms = $forms;

        $requests = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requests);
        $requests->push(Request::create('/admin/locations/1/stammdaten', 'POST'));
    }

    protected function tearDown(): void
    {
        $requests = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requests);
        while (null !== $requests->pop()) {
            // Leave no request behind for the next test.
        }
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function venues(): iterable
    {
        yield 'full' => ['full'];
        yield 'minimal' => ['minimal'];
        yield 'canton only' => ['canton'];
        yield 'region only' => ['region'];
        yield 'with prices, packages, partners, video and answers' => ['priced'];
        yield 'with the numbers of #83 and a usage' => ['form cleanup'];
        yield 'with parking that is not free' => ['paid parking'];
        yield 'with frequent questions' => ['faq'];
        yield 'with a salutation, a free kind and further languages (#96)' => ['contact extras'];
    }

    #[DataProvider('venues')]
    public function test_every_card_saves_what_it_loaded_as_a_no_op(string $shape): void
    {
        $edit = $this->edit($this->venue($shape));

        foreach (VenueCard::cases() as $card) {
            $form = $this->card($card, $edit);
            $form->submit(self::values($form->createView()));

            self::assertTrue($form->isSynchronized(), $card->value);
            if (VenueCard::Terms === $card && null === $edit->mainKind) {
                // The Merkmale card asks for the Haupt-Art on every save (#59 D4): without one, that is its one error.
                self::assertSame(['mainKind' => ['cms.venue.terms.main_kind_required']], self::errors($form), $shape);
            } else {
                self::assertTrue($form->isValid(), $card->value.': '.$form->getErrors(true));
            }
            self::assertSame([], ChangedFields::between($card->dataClass()::from($edit), $form->getData()), $card->value);
        }
    }

    public function test_a_managers_regions_card_states_regions_only(): void
    {
        $edit = $this->edit(DetailVenues::minimal());

        $staff = $this->card(VenueCard::Regions, $edit);
        $manager = $this->forms->createNamed(VenueCard::Regions->formName(), VenueRegionsType::class, VenueRegionsData::from($edit), [
            'venue' => $edit,
            'csrf_protection' => false,
            'staff' => false,
        ]);

        self::assertSame(['loadedAt', 'stated', 'primary', 'primaryLocked'], array_keys($staff->all()));
        self::assertSame(['loadedAt', 'stated'], array_keys($manager->all()));
        $manager->submit(self::values($manager->createView()));
        self::assertTrue($manager->isValid(), (string) $manager->getErrors(true));
        self::assertSame([], ChangedFields::between(VenueRegionsData::from($edit), $manager->getData()));
    }

    public function test_an_unparseable_number_in_an_otherwise_unchanged_card_counts_as_touched(): void
    {
        $edit = $this->edit(DetailVenues::minimal());
        $saver = self::getContainer()->get(VenueCardSaver::class);
        self::assertInstanceOf(VenueCardSaver::class, $saver);

        $untouched = $this->card(VenueCard::Prices, $edit);
        $untouched->submit(self::values($untouched->createView()));
        $unparseable = $this->card(VenueCard::Prices, $edit);
        $unparseable->submit(self::merge(self::values($unparseable->createView()), ['roomRentFrom' => 'abc']));

        self::assertFalse($saver->isTouched($untouched, $edit));
        self::assertSame([], ChangedFields::between(VenuePricesData::from($edit), $unparseable->getData()));
        self::assertTrue($saver->isTouched($unparseable, $edit));
        self::assertSame(VenueCardSaveOutcome::Invalid, $saver->save($unparseable, $edit->number(), $edit));
    }

    public function test_the_terms_card_with_a_haupt_art_saves_what_it_loaded_as_a_no_op(): void
    {
        $venue = DetailVenues::full($this->em);
        // full() is an Apéro-Location with the weitere Art villa and the Stil romantic.
        $venue->changeMainKind(VenueKind::Hall);
        $this->em->flush();
        $edit = $this->edit($venue);

        $form = $this->card(VenueCard::Terms, $edit);
        $view = $form->createView();
        self::assertSame('hall', $view['mainKind']->vars['value']);
        self::assertTrue($view['aperoLocation']->vars['checked']);
        $values = self::values($view);
        self::assertSame([['villa'], ['romantic'], ['lake'], 'lake'], [$values['kind'], $values['style'], $values['setting'], $values['mainSetting']]);
        $form->submit($values);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertSame([], ChangedFields::between(VenueTermsData::from($edit), $form->getData()));
    }

    public function test_the_terms_card_carries_all_five_fields_to_its_command(): void
    {
        // full() is an Apéro-Location since #59; switched off here, so the submitted field is a change.
        $venue = DetailVenues::full($this->em);
        $venue->changeAperoLocation(false);
        $edit = $this->edit($this->withMainKind($venue));
        $form = $this->card(VenueCard::Terms, $edit);
        $form->submit(self::merge(self::values($form->createView()), [
            'mainKind' => 'castle',
            'kind' => ['hotel', 'villa', 'winery'],
            'setting' => ['forest', 'lake'],
            'mainSetting' => 'forest',
            'style' => ['historic', 'romantic'],
            'aperoLocation' => '1',
        ]));

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        $changed = ChangedFields::between(VenueTermsData::from($edit), $form->getData());
        self::assertSame(['mainKind', 'terms.setting', 'terms.kind', 'terms.style', 'mainSetting', 'aperoLocation'], $changed);
        $command = $form->getData()->toCommand($edit->number(), $edit, $changed);
        self::assertInstanceOf(ChangeVenueTerms::class, $command);
        self::assertSame([VenueKind::Castle, true, ['setting' => 'forest']], [$command->mainKind, $command->aperoLocation, $command->main]);
        self::assertEqualsCanonicalizing(['hotel', 'villa', 'winery'], $command->terms['kind']);
        self::assertEqualsCanonicalizing(['forest', 'lake'], $command->terms['setting']);
        self::assertEqualsCanonicalizing(['historic', 'romantic'], $command->terms['style']);
        self::assertSame(array_map(static fn (TermGroup $group): string => $group->value, VenueTermsData::GROUPS), array_keys($command->terms));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}> changed values, the field with the error, its message key
     */
    public static function kindRules(): iterable
    {
        yield 'four weitere Arten' => [['mainKind' => 'castle', 'kind' => ['hall', 'hotel', 'villa', 'winery']], 'kind', 'cms.venue.terms.too_many_kinds'];
        yield 'the Haupt-Art among the weitere Arten' => [['mainKind' => 'castle', 'kind' => ['castle', 'villa']], 'kind', 'cms.venue.terms.main_kind_among_kinds'];
        yield 'no Haupt-Art' => [['mainKind' => ''], 'mainKind', 'cms.venue.terms.main_kind_required'];
        yield 'a free kind with another Haupt-Art (#96)' => [['mainKind' => 'castle', 'texts' => ['de' => ['customKind' => 'Zirkuszelt']]], 'customKind', 'cms.venue.terms.custom_kind_needs_special'];
        yield 'a free kind without a Haupt-Art' => [['mainKind' => '', 'texts' => ['de' => ['customKind' => 'Zirkuszelt']]], 'mainKind', 'cms.venue.terms.main_kind_required'];
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('kindRules')]
    public function test_the_terms_card_refuses_what_breaks_a_kind_rule(array $changes, string $field, string $message): void
    {
        $edit = $this->edit($this->withMainKind(DetailVenues::full($this->em)));
        $form = $this->card(VenueCard::Terms, $edit);
        $form->submit(self::merge(self::values($form->createView()), $changes));

        self::assertSame([$field => [$message]], self::errors($form));
    }

    /** #96: the cards load the salutation, the free kind and the further languages, and send them back as they were. */
    public function test_the_contact_terms_and_wedding_cards_send_back_the_texts_they_loaded(): void
    {
        $edit = $this->edit($this->withContactExtras(DetailVenues::full($this->em)));
        self::assertSame('ms', $this->card(VenueCard::Contact, $edit)->createView()['salutation']->vars['value']);
        $command = static fn (VenueCard $card): object => $card->dataClass()::from($edit)->toCommand($edit->number(), $edit, ['x']);

        $contact = $command(VenueCard::Contact);
        self::assertInstanceOf(ChangeVenueContact::class, $contact);
        self::assertSame([ContactSalutation::Ms, 'Anna Muster'], [$contact->salutation, $contact->contactPerson]);

        $terms = $command(VenueCard::Terms);
        self::assertInstanceOf(ChangeVenueTerms::class, $terms);
        self::assertSame([VenueKind::Special, ['de' => 'Zirkuszelt']], [$terms->mainKind, $terms->customKinds]);

        $wedding = $command(VenueCard::Wedding);
        self::assertInstanceOf(ChangeVenueWeddingFacts::class, $wedding);
        self::assertSame('Portugiesisch', $wedding->texts['de']['languagesOther'] ?? null);
    }

    public function test_a_changed_salutation_and_further_languages_are_named_and_reach_their_commands(): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));

        $contact = $this->card(VenueCard::Contact, $edit);
        $contact->submit(self::merge(self::values($contact->createView()), ['salutation' => 'mr']));
        self::assertTrue($contact->isValid(), (string) $contact->getErrors(true));
        $changed = ChangedFields::between(VenueCard::Contact->dataClass()::from($edit), $contact->getData());
        self::assertSame(['salutation'], $changed);
        $command = $contact->getData()->toCommand($edit->number(), $edit, $changed);
        self::assertInstanceOf(ChangeVenueContact::class, $command);
        self::assertSame(ContactSalutation::Mr, $command->salutation);

        $wedding = $this->card(VenueCard::Wedding, $edit);
        $wedding->submit(self::merge(self::values($wedding->createView()), ['texts' => ['de' => ['languagesOther' => ' Portugiesisch, Kroatisch ']]]));
        self::assertTrue($wedding->isValid(), (string) $wedding->getErrors(true));
        $changed = ChangedFields::between(VenueWeddingData::from($edit), $wedding->getData());
        self::assertSame(['texts.de.languagesOther'], $changed);
        $command = $wedding->getData()->toCommand($edit->number(), $edit, $changed);
        self::assertInstanceOf(ChangeVenueWeddingFacts::class, $command);
        self::assertSame(
            ['ambience' => 'Romantisch am Wasser', 'partyNote' => 'Musik im Saal bis 2 Uhr.', 'languagesOther' => 'Portugiesisch, Kroatisch'],
            $command->texts['de'],
        );
    }

    public function test_a_free_kind_goes_with_the_haupt_art_special(): void
    {
        $edit = $this->edit($this->withMainKind(DetailVenues::full($this->em)));
        $form = $this->card(VenueCard::Terms, $edit);
        $form->submit(self::merge(self::values($form->createView()), ['mainKind' => 'special', 'texts' => ['de' => ['customKind' => 'Zirkuszelt']]]));

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        $changed = ChangedFields::between(VenueTermsData::from($edit), $form->getData());
        self::assertSame(['mainKind', 'texts.de.customKind'], $changed);
        $command = $form->getData()->toCommand($edit->number(), $edit, $changed);
        self::assertInstanceOf(ChangeVenueTerms::class, $command);
        self::assertSame([VenueKind::Special, ['de' => 'Zirkuszelt']], [$command->mainKind, $command->customKinds]);
    }

    /** The message stands at the text, not at the Haupt-Art: `texts[de].customKind`. */
    public function test_a_free_kind_with_another_haupt_art_is_refused_at_its_field(): void
    {
        $edit = $this->edit($this->withContactExtras(DetailVenues::full($this->em)));
        $form = $this->card(VenueCard::Terms, $edit);
        $form->submit(self::merge(self::values($form->createView()), ['mainKind' => 'castle']));

        self::assertSame(['customKind' => ['cms.venue.terms.custom_kind_needs_special']], self::errors($form));
        self::assertCount(1, $form->get('texts')->get('de')->get('customKind')->getErrors());

        $emptied = $this->card(VenueCard::Terms, $edit);
        $emptied->submit(self::merge(self::values($emptied->createView()), ['mainKind' => 'castle', 'texts' => ['de' => ['customKind' => '']]]));
        self::assertTrue($emptied->isValid(), (string) $emptied->getErrors(true));
    }

    public function test_every_card_builds_its_command(): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));

        foreach (VenueCard::cases() as $card) {
            $data = $card->dataClass()::from($edit);
            if (VenueCard::Package === $card) {
                // ChangeVenuePackage carries no form state (#65): no stale token and no field list, the pair is written whole.
                $command = $data->toCommand($edit->number(), $edit, ['x']);
                self::assertInstanceOf(ChangeVenuePackage::class, $command);
                self::assertSame($edit->number(), $command->venueNumber);
                continue;
            }
            $command = get_object_vars($data->toCommand($edit->number(), $edit, ['x']));

            self::assertSame([$edit->number(), $edit->loadedAt, ['x']], [$command['venueNumber'], $command['loadedAt'], $command['changedFields']], $card->value);
        }
    }

    /** The cards of #70 carry what they loaded into their commands: Rappen, rows in position order, the canonical link. */
    public function test_the_price_list_and_story_cards_build_their_commands_from_what_they_loaded(): void
    {
        $edit = $this->edit(DetailVenues::withPricesAndLists($this->em, DetailVenues::full($this->em)));
        $command = static fn (VenueCard $card): object => $card->dataClass()::from($edit)->toCommand($edit->number(), $edit, ['x']);

        $prices = $command(VenueCard::Prices);
        self::assertInstanceOf(ChangeVenuePrices::class, $prices);
        self::assertSame([150_000, 400_000, 14_500, 500_000, PriceLevel::Medium], [$prices->roomRentFromRappen, $prices->roomRentToRappen, $prices->menuFromRappen, $prices->minimumSpendRappen, $prices->priceLevel]);

        $packages = $command(VenueCard::WeddingPackages);
        self::assertInstanceOf(ChangeVenueWeddingPackages::class, $packages);
        self::assertSame([
            ['title' => 'Ganztag', 'priceRappen' => 18_500, 'priceUnit' => 'per_guest', 'content' => "Apéro\nMenü", 'minGuests' => 40],
            ['title' => 'Abendpaket', 'priceRappen' => 1_250_000, 'priceUnit' => 'flat', 'content' => null, 'minGuests' => null],
        ], $packages->packages);

        $partners = $command(VenueCard::Partners);
        self::assertInstanceOf(ChangeVenuePartners::class, $partners);
        self::assertSame([
            ['category' => 'photography', 'name' => 'Foto Muster', 'website' => 'https://foto.example'],
            ['category' => 'dj', 'name' => 'DJ Beat', 'website' => null],
        ], $partners->partners);

        $story = $command(VenueCard::Story);
        self::assertInstanceOf(ChangeVenueStory::class, $story);
        self::assertSame('https://vimeo.com/76979871', $story->videoUrl);
        self::assertSame(['de' => ['answerUnique' => 'Der Blick über den See.', 'answerPhotoSpot' => 'Am Steg', 'answerTip' => null]], $story->answers);
    }

    /** #83: the card «Häufige Fragen» loads the entries in position order and sends them back as they were. */
    public function test_the_faq_card_builds_its_command_from_what_it_loaded(): void
    {
        $edit = $this->edit(DetailVenues::withFaqEntries($this->em, DetailVenues::full($this->em)));

        $data = VenueCard::Faq->dataClass()::from($edit);
        $command = $data->toCommand($edit->number(), $edit, ['rows']);

        self::assertInstanceOf(ChangeVenueFaqEntries::class, $command);
        self::assertSame([
            ['question' => 'Gibt es Parkplätze?', 'answer' => "Ja, 40 vor dem Haus.\nSie sind gratis."],
            ['question' => 'Dürfen Hunde mit?', 'answer' => 'Ja, an der Leine.'],
        ], $command->entries);
    }

    /** #79: the Hochzeit and Preise cards load their new fields, so an idle save sends the stored values back. */
    public function test_the_wedding_and_prices_cards_send_back_the_ausstattung_fields_they_loaded(): void
    {
        $venue = DetailVenues::full($this->em);
        $this->connection->executeStatement(
            'UPDATE venues SET has_curfew = TRUE, curfew_extendable = TRUE, hotel_nearby_km = 3.5, external_caterer_fee_rappen = 40000 WHERE id = ?',
            [$venue->id()],
        );
        $edit = $this->edit($venue);
        $command = static fn (VenueCard $card): object => $card->dataClass()::from($edit)->toCommand($edit->number(), $edit, ['x']);

        $wedding = $command(VenueCard::Wedding);
        self::assertInstanceOf(ChangeVenueWeddingFacts::class, $wedding);
        self::assertSame([true, '3.5'], [$wedding->curfewExtendable, $wedding->hotelNearbyKm]);

        $prices = $command(VenueCard::Prices);
        self::assertInstanceOf(ChangeVenuePrices::class, $prices);
        self::assertSame(40_000, $prices->externalCatererFeeRappen);
    }

    /** #79: «Sperrstunde verlängerbar» and «Hotel in der Nähe» are fields of the Hochzeit card; a change is named and reaches the command. */
    public function test_a_change_of_the_curfew_extension_and_the_hotel_reaches_the_wedding_command(): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));
        $form = $this->card(VenueCard::Wedding, $edit);
        $values = self::values($form->createView());
        $values['hasCurfew'] = 'yes';
        $values['curfewExtendable'] = 'no';
        $values['hotelNearbyKm'] = '2,5';
        $form->submit($values);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertSame(['curfewExtendable', 'hotelNearbyKm'], ChangedFields::between(VenueCard::Wedding->dataClass()::from($edit), $form->getData()));
        $command = $form->getData()->toCommand($edit->number(), $edit, []);
        self::assertInstanceOf(ChangeVenueWeddingFacts::class, $command);
        self::assertSame([true, false, '2.5'], [$command->hasCurfew, $command->curfewExtendable, $command->hotelNearbyKm]);
    }

    /**
     * #83 (P-8, P-10): catering, corkage (whole francs → Rappen), rooms to sleep in, parking spaces and «gratis»
     * are fields of the Hochzeit card; each change is named and reaches the command, and the usage radio is one code
     * the command carries as a list.
     */
    public function test_the_form_cleanup_fields_of_the_wedding_card_reach_the_command(): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));
        $form = $this->card(VenueCard::Wedding, $edit);
        $view = $form->createView();
        self::assertSame(['', 'exclusive', 'multiple_weddings', 'wedding_and_regular'], array_values(array_map(static fn (FormView $radio): string => $radio->vars['value'], $view['usage']->children)));
        self::assertSame('term_choice.unknown', $view['usage']->children['placeholder']->vars['label']);
        self::assertFalse($view['usage']->vars['multiple']);
        self::assertSame(['yes', 'no', 'unknown'], array_values(array_map(static fn (FormView $radio): string => $radio->vars['value'], $view['parkingFree']->children)));
        self::assertArrayNotHasKey('capacitySeated', $view->children);
        self::assertArrayNotHasKey('vendor', $view->children);
        self::assertSame(['ambience', 'partyNote', 'languagesOther'], array_keys($view['texts']['de']->children));

        $values = self::values($view);
        $values['catering'] = 'own_only';
        $values['corkageChf'] = '15';
        $values['overnightRooms'] = '12';
        $values['parkingSpaces'] = '40';
        $values['parkingFree'] = 'yes';
        self::assertSame('exclusive', $values['usage']);
        $values['usage'] = 'multiple_weddings';
        $form->submit($values);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertSame(
            ['catering', 'corkageChf', 'overnightRooms', 'parkingSpaces', 'parkingFree', 'usage'],
            ChangedFields::between(VenueCard::Wedding->dataClass()::from($edit), $form->getData()),
        );
        $command = $form->getData()->toCommand($edit->number(), $edit, []);
        self::assertInstanceOf(ChangeVenueWeddingFacts::class, $command);
        self::assertSame(
            [Catering::OwnOnly, 1_500, 12, 40, true, ['multiple_weddings']],
            [$command->catering, $command->corkageRappen, $command->overnightRooms, $command->parkingSpaces, $command->parkingFree, $command->terms[TermGroup::Usage->value]],
        );
    }

    /** #83 P-10: the usage is one radio group, so even two posted codes reach the command as one (the handler refuses more). */
    public function test_the_usage_radio_never_carries_two_codes(): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));
        $form = $this->card(VenueCard::Wedding, $edit);
        $values = self::values($form->createView());
        $values['usage'] = ['exclusive', 'multiple_weddings'];
        $form->submit($values);

        $command = $form->getData()->toCommand($edit->number(), $edit, []);
        self::assertInstanceOf(ChangeVenueWeddingFacts::class, $command);
        self::assertCount(1, $command->terms[TermGroup::Usage->value]);
    }

    /** #83: «Keine Angabe» on the usage radio and on «gratis» empty the usage and leave «gratis» unknown. */
    public function test_no_usage_and_an_unknown_free_parking_reach_the_command_as_empty(): void
    {
        // DetailVenues::full() has the usage `exclusive`.
        $venue = DetailVenues::withFormCleanup($this->em, DetailVenues::full($this->em));
        $edit = $this->edit($venue);
        $form = $this->card(VenueCard::Wedding, $edit);
        $values = self::values($form->createView());
        self::assertSame(['exclusive', 'yes', '15'], [$values['usage'], $values['parkingFree'], $values['corkageChf']]);
        $values['usage'] = '';
        $values['parkingFree'] = 'unknown';
        $values['corkageChf'] = '0';
        $form->submit($values);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertSame(['corkageChf', 'parkingFree', 'usage'], ChangedFields::between(VenueCard::Wedding->dataClass()::from($edit), $form->getData()));
        $command = $form->getData()->toCommand($edit->number(), $edit, []);
        self::assertInstanceOf(ChangeVenueWeddingFacts::class, $command);
        self::assertSame([0, null, []], [$command->corkageRappen, $command->parkingFree, $command->terms[TermGroup::Usage->value]]);
    }

    /** #79: the caterer fee is whole francs on the card and Rappen in the command; empty is none. */
    public function test_a_change_of_the_caterer_fee_reaches_the_prices_command(): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));
        $form = $this->card(VenueCard::Prices, $edit);
        $values = self::values($form->createView());
        $values['externalCatererFee'] = '450';
        $form->submit($values);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertSame(['externalCatererFee'], ChangedFields::between(VenueCard::Prices->dataClass()::from($edit), $form->getData()));
        $command = $form->getData()->toCommand($edit->number(), $edit, []);
        self::assertInstanceOf(ChangeVenuePrices::class, $command);
        self::assertSame(45_000, $command->externalCatererFeeRappen);
    }

    /** #79: the Rechnung and Angebot cards build their commands; the offer days travel as `Y-m-d`, the texts per locale. */
    public function test_the_billing_and_offer_cards_reach_their_commands(): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));

        $billing = $this->card(VenueCard::Billing, $edit);
        $values = self::values($billing->createView());
        $values['legalName'] = 'Seeblick Gastro AG';
        $values['billingAddress'] = "Postfach\r\n8001 Zürich";
        $billing->submit($values);
        self::assertTrue($billing->isValid(), (string) $billing->getErrors(true));
        $command = $billing->getData()->toCommand($edit->number(), $edit, []);
        self::assertInstanceOf(ChangeVenueBilling::class, $command);
        self::assertSame(['Seeblick Gastro AG', "Postfach\n8001 Zürich"], [$command->legalName, $command->billingAddress]);

        $offer = $this->card(VenueCard::Offer, $edit);
        $values = self::values($offer->createView());
        $values['offerFrom'] = '2026-11-01';
        $values['offerUntil'] = '';
        $values['offerTexts']['de'] = 'Nov.–März −20 %';
        $offer->submit($values);
        self::assertTrue($offer->isValid(), (string) $offer->getErrors(true));
        self::assertSame(['offerFrom', 'offerTexts.de'], ChangedFields::between(VenueCard::Offer->dataClass()::from($edit), $offer->getData()));
        $command = $offer->getData()->toCommand($edit->number(), $edit, []);
        self::assertInstanceOf(ChangeVenueOffer::class, $command);
        self::assertSame(['2026-11-01', null, ['de' => 'Nov.–März −20 %']], [$command->from, $command->until, $command->texts]);
    }

    public function test_coordinates_round_trip_exactly(): void
    {
        $venue = DetailVenues::full($this->em);
        $this->connection->executeStatement('UPDATE venues SET lat = 47.269412, lng = 8.548023 WHERE id = ?', [$venue->id()]);
        $edit = $this->edit($venue);

        $form = $this->card(VenueCard::Address, $edit);
        $view = $form->createView();
        self::assertSame('47.269412', $view['lat']->vars['value']);
        $form->submit(self::values($view));

        $command = $form->getData()->toCommand($edit->number(), $edit, []);
        self::assertInstanceOf(RelocateVenue::class, $command);
        self::assertSame([47.269412, 8.548023], [$command->lat, $command->lng]);
    }

    public function test_a_change_names_the_field_and_reaches_the_command(): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));
        $form = $this->card(VenueCard::Basics, $edit);
        $values = self::values($form->createView());
        $values['name'] = 'Schloss Seeblick Neu';
        $values['capacityMax'] = '400';
        $form->submit($values);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        $changed = ChangedFields::between(VenueCard::Basics->dataClass()::from($edit), $form->getData());
        self::assertSame(['name', 'capacityMax'], $changed);
        $command = $form->getData()->toCommand($edit->number(), $edit, $changed);
        self::assertInstanceOf(ChangeVenueBasics::class, $command);
        self::assertSame(['Schloss Seeblick Neu', null, 400], [$command->name, $command->newSlug, $command->capacityMax]);
    }

    public function test_the_package_card_carries_package_and_award_to_its_command(): void
    {
        // full() is Premium with the award Beliebte Location.
        $edit = $this->edit(DetailVenues::full($this->em));
        $form = $this->card(VenueCard::Package, $edit);
        $view = $form->createView();
        self::assertSame(['premium', 'beliebte_location'], [$view['package']->vars['value'], $view['award']->vars['value']]);
        $form->submit(self::merge(self::values($view), ['package' => 'standard', 'award' => '']));

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        $changed = ChangedFields::between(VenueCard::Package->dataClass()::from($edit), $form->getData());
        self::assertSame(['package', 'award'], $changed);
        $command = $form->getData()->toCommand($edit->number(), $edit, $changed);
        self::assertInstanceOf(ChangeVenuePackage::class, $command);
        self::assertSame([$edit->number(), Package::Standard, null], [$command->venueNumber, $command->package, $command->award]);

        // The award on its own is a change too; the package then travels as loaded.
        $awardOnly = $this->card(VenueCard::Package, $edit);
        $awardOnly->submit(self::merge(self::values($awardOnly->createView()), ['award' => 'empfehlung']));
        self::assertSame(['award'], ChangedFields::between(VenueCard::Package->dataClass()::from($edit), $awardOnly->getData()));
        $command = $awardOnly->getData()->toCommand($edit->number(), $edit, ['award']);
        self::assertInstanceOf(ChangeVenuePackage::class, $command);
        self::assertSame([Package::Premium, Award::Empfehlung], [$command->package, $command->award]);
        self::assertFalse($command->granted);

        // The tick «Vorläufig zugeteilt» (issue #23) travels with the pair; with Gratis it is a field error.
        $granted = $this->card(VenueCard::Package, $edit);
        $granted->submit(self::merge(self::values($granted->createView()), ['granted' => '1']));
        self::assertTrue($granted->isValid(), (string) $granted->getErrors(true));
        self::assertSame(['granted'], ChangedFields::between(VenueCard::Package->dataClass()::from($edit), $granted->getData()));
        $command = $granted->getData()->toCommand($edit->number(), $edit, ['granted']);
        self::assertInstanceOf(ChangeVenuePackage::class, $command);
        self::assertSame([Package::Premium, Award::BeliebteLocation, true], [$command->package, $command->award, $command->granted]);

        $gratis = $this->card(VenueCard::Package, $edit);
        $gratis->submit(self::merge(self::values($gratis->createView()), ['package' => 'free', 'granted' => '1']));
        self::assertFalse($gratis->isValid());
        self::assertSame(['granted' => ['cms.venue.package.granted_needs_paid']], self::errors($gratis));
    }

    public function test_a_new_slug_is_passed_only_when_it_differs(): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));
        $form = $this->card(VenueCard::Basics, $edit);
        $values = self::values($form->createView());
        $values['slug'] = 'schloss-am-see';
        $form->submit($values);

        $command = $form->getData()->toCommand($edit->number(), $edit, ['slug']);
        self::assertInstanceOf(ChangeVenueBasics::class, $command);
        self::assertSame('schloss-am-see', $command->newSlug);
    }

    /**
     * @return iterable<string, array{VenueCard, array<string, mixed>, string}> card, changed values, the field with the error
     */
    public static function invalid(): iterable
    {
        yield 'name without letters' => [VenueCard::Basics, ['name' => '!!!'], 'name'];
        yield 'blank name' => [VenueCard::Basics, ['name' => ''], 'name'];
        yield 'name too long' => [VenueCard::Basics, ['name' => str_repeat('a', 151)], 'name'];
        yield 'blank slug' => [VenueCard::Basics, ['slug' => ''], 'slug'];
        yield 'slug with a capital' => [VenueCard::Basics, ['slug' => 'Schloss'], 'slug'];
        yield 'slug with a hyphen at the end' => [VenueCard::Basics, ['slug' => 'schloss-'], 'slug'];
        yield 'slug of invalid UTF-8' => [VenueCard::Basics, ['slug' => "schl\xffoss"], 'slug'];
        yield 'max below min' => [VenueCard::Basics, ['capacityMin' => '200', 'capacityMax' => '100'], 'capacityMax'];
        yield 'max 0' => [VenueCard::Basics, ['capacityMax' => '0'], 'capacityMax'];
        yield 'max 50001' => [VenueCard::Basics, ['capacityMax' => '50001'], 'capacityMax'];
        yield 'blank summary in the default locale' => [VenueCard::Texts, ['texts' => ['de' => ['summary' => ' ']]], 'texts'];
        yield 'summary above 160 characters (#83)' => [VenueCard::Texts, ['texts' => ['de' => ['summary' => str_repeat('a', 161)]]], 'texts'];
        yield 'description with a NUL' => [VenueCard::Texts, ['texts' => ['de' => ['description' => "a\0b"]]], 'texts'];
        yield 'town without a ZIP' => [VenueCard::Address, ['town' => 'Meilen'], 'town'];
        yield 'town of invalid UTF-8' => [VenueCard::Address, ['town' => "8706 Mei\xfflen"], 'town'];
        yield 'street without a town' => [VenueCard::Address, ['town' => '', 'street' => 'Seestrasse 1'], 'street'];
        yield 'lat alone' => [VenueCard::Address, ['lng' => ''], 'lng'];
        yield 'lat out of Switzerland' => [VenueCard::Address, ['lat' => '48.1'], 'lat'];
        yield 'lng out of Switzerland' => [VenueCard::Address, ['lng' => '11'], 'lng'];
        yield 'lat not a number' => [VenueCard::Address, ['lat' => '47.3a'], 'lat'];
        yield 'lat of invalid UTF-8' => [VenueCard::Address, ['lat' => "47.\xff"], 'lat'];
        yield 'distance over 500' => [VenueCard::Address, ['stationKm' => '500.1'], 'stationKm'];
        yield 'distance with two decimals' => [VenueCard::Address, ['stationKm' => '1.25'], 'stationKm'];
        yield 'distance name without km' => [VenueCard::Address, ['highwayKm' => '', 'highwayName' => 'A3'], 'highwayKm'];
        yield 'unknown term' => [VenueCard::Terms, ['kind' => ['palace-on-the-moon']], 'kind'];
        yield 'unknown Haupt-Art' => [VenueCard::Terms, ['mainKind' => 'palace'], 'mainKind'];
        yield 'free kind too long' => [VenueCard::Terms, ['mainKind' => 'special', 'texts' => ['de' => ['customKind' => str_repeat('a', 61)]]], 'texts'];
        yield 'free kind with a NUL' => [VenueCard::Terms, ['mainKind' => 'special', 'texts' => ['de' => ['customKind' => "Zirkus\0zelt"]]], 'texts'];
        yield 'main setting not selected' => [VenueCard::Terms, ['setting' => [], 'mainSetting' => 'lake'], 'mainSetting'];
        yield 'unknown catering' => [VenueCard::Wedding, ['catering' => 'sometimes'], 'catering'];
        yield 'corkage above the cap' => [VenueCard::Wedding, ['corkageChf' => '10000001'], 'corkageChf'];
        yield 'corkage with centimes' => [VenueCard::Wedding, ['corkageChf' => '15.50'], 'corkageChf'];
        yield 'overnight rooms 0' => [VenueCard::Wedding, ['overnightRooms' => '0'], 'overnightRooms'];
        yield 'overnight rooms 5001' => [VenueCard::Wedding, ['overnightRooms' => '5001'], 'overnightRooms'];
        yield 'parking spaces 100001' => [VenueCard::Wedding, ['parkingSpaces' => '100001'], 'parkingSpaces'];
        yield 'parking free of another answer' => [VenueCard::Wedding, ['parkingFree' => 'sometimes'], 'parkingFree'];
        yield 'unknown usage' => [VenueCard::Wedding, ['usage' => 'party'], 'usage'];
        yield 'standing 50001' => [VenueCard::Wedding, ['capacityStanding' => '50001'], 'capacityStanding'];
        yield 'curfew time without Ja' => [VenueCard::Wedding, ['hasCurfew' => 'unknown', 'curfewAt' => '23:00'], 'curfewAt'];
        yield 'curfew 24:00' => [VenueCard::Wedding, ['hasCurfew' => 'yes', 'curfewAt' => '24:00'], 'curfewAt'];
        yield 'curfew of invalid UTF-8' => [VenueCard::Wedding, ['hasCurfew' => 'yes', 'curfewAt' => "23:\xff"], 'curfewAt'];
        yield 'unknown party value' => [VenueCard::Wedding, ['party' => 'always'], 'party'];
        yield 'ambience too long' => [VenueCard::Wedding, ['texts' => ['de' => ['ambience' => str_repeat('a', 61)]]], 'texts'];
        yield 'further languages too long' => [VenueCard::Wedding, ['texts' => ['de' => ['languagesOther' => str_repeat('a', 121)]]], 'texts'];
        yield 'curfew extendable without Ja' => [VenueCard::Wedding, ['hasCurfew' => 'unknown', 'curfewAt' => '', 'curfewExtendable' => 'yes'], 'curfewExtendable'];
        yield 'hotel 500.1 km' => [VenueCard::Wedding, ['hotelNearbyKm' => '500.1'], 'hotelNearbyKm'];
        yield 'hotel with two decimals' => [VenueCard::Wedding, ['hotelNearbyKm' => '1.25'], 'hotelNearbyKm'];
        yield 'caterer fee above the cap' => [VenueCard::Prices, ['externalCatererFee' => '10000001'], 'externalCatererFee'];
        yield 'legal name too long' => [VenueCard::Billing, ['legalName' => str_repeat('a', 151)], 'legalName'];
        yield 'billing address with a NUL' => [VenueCard::Billing, ['billingAddress' => "Post\0fach"], 'billingAddress'];
        yield 'offer text too long' => [VenueCard::Offer, ['offerTexts' => ['de' => str_repeat('a', 161)]], 'offerTexts'];
        yield 'offer day of another shape' => [VenueCard::Offer, ['offerFrom' => '01.11.2026'], 'offerFrom'];
        yield 'phone of letters' => [VenueCard::Contact, ['phone' => 'Telefon'], 'phone'];
        yield 'phone of invalid UTF-8' => [VenueCard::Contact, ['phone' => "044 123 45 6\xff"], 'phone'];
        yield 'website of invalid UTF-8' => [VenueCard::Contact, ['website' => "https://exa\xffmple.ch"], 'website'];
        yield 'e-mail without a dot in the domain' => [VenueCard::Contact, ['inquiryEmail' => 'info@localhost'], 'inquiryEmail'];
        yield 'e-mail with an umlaut in the local part' => [VenueCard::Contact, ['inquiryEmail' => 'müller@example.ch'], 'inquiryEmail'];
        yield 'e-mail of invalid UTF-8' => [VenueCard::Contact, ['inquiryEmail' => "a\xff@example.ch"], 'inquiryEmail'];
        yield 'website with another scheme' => [VenueCard::Contact, ['website' => 'ftp://example.ch'], 'website'];
        yield 'website too long' => [VenueCard::Contact, ['website' => 'https://example.ch/'.str_repeat('a', 482)], 'website'];
        yield 'Instagram naming no profile' => [VenueCard::Contact, ['instagram' => 'https://example.ch'], 'instagram'];
        yield 'Instagram with a NUL' => [VenueCard::Contact, ['instagram' => "re\0mise"], 'instagram'];
        yield 'unknown salutation' => [VenueCard::Contact, ['salutation' => 'dr'], 'salutation'];
        yield 'contact person with a NUL' => [VenueCard::Contact, ['contactPerson' => "An\0na"], 'contactPerson'];
        yield 'faq question without answer' => [VenueCard::Faq, ['rows' => ['0' => ['question' => 'Parkplätze?']]], 'rows'];
        yield 'faq answer without question' => [VenueCard::Faq, ['rows' => ['0' => ['answer' => 'Ja.']]], 'rows'];
        yield 'faq question above 200' => [VenueCard::Faq, ['rows' => ['0' => ['question' => str_repeat('f', 201), 'answer' => 'Ja.']]], 'rows'];
        yield 'faq answer above 1000' => [VenueCard::Faq, ['rows' => ['0' => ['question' => 'Parkplätze?', 'answer' => str_repeat('a', 1001)]]], 'rows'];
        yield 'faq answer with a NUL' => [VenueCard::Faq, ['rows' => ['0' => ['question' => 'Parkplätze?', 'answer' => "J\0a"]]], 'rows'];
        yield 'a token with letters' => [VenueCard::Contact, ['loadedAt' => '17000x'], ''];
        yield 'a token of invalid UTF-8' => [VenueCard::Contact, ['loadedAt' => "17000\xff"], ''];
        yield 'unknown package' => [VenueCard::Package, ['package' => 'gold'], 'package'];
        yield 'no package' => [VenueCard::Package, ['package' => ''], 'package'];
        yield 'a package of invalid UTF-8' => [VenueCard::Package, ['package' => "\xff"], 'package'];
        yield 'unknown award' => [VenueCard::Package, ['award' => 'best'], 'award'];
        yield 'place ID with a space' => [VenueCard::Google, ['placeId' => 'ChIJN1t tDeuEmsRUsoyG83frY4'], 'placeId'];
        yield 'place ID of 9 characters' => [VenueCard::Google, ['placeId' => 'ChIJN1t_t'], 'placeId'];
        yield 'place ID of invalid UTF-8' => [VenueCard::Google, ['placeId' => "ChIJN1t_tDeu\xffEmsRUso"], 'placeId'];
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('invalid')]
    public function test_a_rule_is_a_field_error(VenueCard $card, array $changes, string $field): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));
        $form = $this->card($card, $edit);
        $form->submit(self::merge(self::values($form->createView()), $changes));

        self::assertFalse($form->isValid());
        $target = '' === $field ? $form : $form->get($field);
        self::assertGreaterThan(0, \count($target->getErrors(true)), (string) $form->getErrors(true));
    }

    public function test_comma_decimals_are_read_as_points(): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));
        $form = $this->card(VenueCard::Address, $edit);
        $values = self::values($form->createView());
        $values['stationKm'] = '0,7';
        $form->submit($values);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        $command = $form->getData()->toCommand($edit->number(), $edit, ['stationKm']);
        self::assertInstanceOf(RelocateVenue::class, $command);
        self::assertSame('0.7', $command->stationKm);
    }

    public function test_a_google_place_id_is_trimmed_and_reaches_the_command(): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));
        $form = $this->card(VenueCard::Google, $edit);
        $values = self::values($form->createView());
        $values['placeId'] = '  ChIJN1t_tDeuEmsRUsoyG83frY4 ';
        $form->submit($values);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        $changed = ChangedFields::between(VenueCard::Google->dataClass()::from($edit), $form->getData());
        self::assertSame(['placeId'], $changed);
        $command = $form->getData()->toCommand($edit->number(), $edit, $changed);
        self::assertInstanceOf(ChangeVenueGooglePlace::class, $command);
        self::assertSame(['ChIJN1t_tDeuEmsRUsoyG83frY4', false], [$command->placeId, $command->ratingHidden]);
    }

    public function test_a_wrong_google_place_id_names_its_rule(): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));
        $form = $this->card(VenueCard::Google, $edit);
        $values = self::values($form->createView());
        $values['placeId'] = 'ChIJ <script>';
        $form->submit($values);

        $errors = $form->get('placeId')->getErrors();
        self::assertCount(1, $errors);
        $error = $errors[0];
        self::assertInstanceOf(FormError::class, $error);
        self::assertSame('cms.venue.google.place_id_format', $error->getMessageTemplate());
    }

    public function test_an_emptied_google_place_id_is_null_and_takes_the_switch_along(): void
    {
        $venue = DetailVenues::full($this->em);
        $this->connection->executeStatement("UPDATE venues SET google_place_id = 'ChIJN1t_tDeuEmsRUsoyG83frY4', google_rating_hidden = true WHERE id = ?", [$venue->id()]);
        $edit = $this->edit($venue);
        $form = $this->card(VenueCard::Google, $edit);
        $view = $form->createView();
        self::assertTrue($view['ratingHidden']->vars['checked']);
        $values = self::values($view);
        $values['placeId'] = '';
        $form->submit($values);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        $command = $form->getData()->toCommand($edit->number(), $edit, ['placeId']);
        self::assertInstanceOf(ChangeVenueGooglePlace::class, $command);
        self::assertNull($command->placeId);
    }

    public function test_the_town_centre_press_reaches_the_command(): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));
        $form = $this->card(VenueCard::Address, $edit);
        $values = self::values($form->createView());
        $values['useTownCentre'] = '';
        $form->submit($values);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        $data = $form->getData();
        self::assertInstanceOf(VenueAddressData::class, $data);
        self::assertTrue($data->useTownCentre);
        self::assertSame([], ChangedFields::between(VenueAddressData::from($edit), $data));
        $command = $data->toCommand($edit->number(), $edit, []);
        self::assertInstanceOf(RelocateVenue::class, $command);
        self::assertTrue($command->useTownCentre);
    }

    public function test_saving_without_the_button_does_not_press_it(): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));
        $form = $this->card(VenueCard::Address, $edit);
        $form->submit(self::values($form->createView()));

        self::assertFalse($form->getData()->useTownCentre);
    }

    public function test_regions_are_offered_only_without_town_or_canton_and_cleared_by_one(): void
    {
        self::assertFalse($this->card(VenueCard::Address, $this->edit(DetailVenues::full($this->em)))->has('regions'));
        self::assertFalse($this->card(VenueCard::Address, $this->edit(DetailVenues::inCantonOnly()))->has('regions'));

        $edit = $this->edit(DetailVenues::inRegionOnly($this->em, 'Basel'));
        $form = $this->card(VenueCard::Address, $edit);
        self::assertTrue($form->has('regions'));
        $values = self::values($form->createView());
        self::assertSame('Basel', $values['regions']['de']);

        $values['canton'] = 'bs';
        $form->submit($values);
        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        $changed = ChangedFields::between(VenueAddressData::from($edit), $form->getData());
        self::assertSame(['canton'], $changed);
        $command = $form->getData()->toCommand($edit->number(), $edit, $changed);
        self::assertInstanceOf(RelocateVenue::class, $command);
        self::assertSame(['bs', true, ['de' => 'Basel']], [$command->cantonCode, $command->regionCleared, $command->regions]);
    }

    public function test_a_crlf_description_is_stored_with_lf(): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));
        $form = $this->card(VenueCard::Texts, $edit);
        $values = self::values($form->createView());
        $values['texts']['de']['description'] = "Erster Absatz.\r\n\r\nZweiter Absatz.  ";
        $form->submit($values);

        $command = $form->getData()->toCommand($edit->number(), $edit, []);
        self::assertInstanceOf(ChangeVenueTexts::class, $command);
        self::assertSame("Erster Absatz.\n\nZweiter Absatz.", $command->texts['de']['description']);
    }

    public function test_the_curfew_time_reads_and_writes_h_i(): void
    {
        $edit = $this->edit(DetailVenues::full($this->em));
        $form = $this->card(VenueCard::Wedding, $edit);
        $values = self::values($form->createView());
        $values['hasCurfew'] = 'yes';
        $values['curfewAt'] = '00:30';
        $form->submit($values);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        $command = $form->getData()->toCommand($edit->number(), $edit, []);
        self::assertInstanceOf(ChangeVenueWeddingFacts::class, $command);
        self::assertSame([true, '00:30'], [$command->hasCurfew, $command->curfewAt]);
    }

    public function test_the_cards_own_the_groups_their_handlers_replace(): void
    {
        self::assertSame(ChangeVenueTermsHandler::GROUPS, VenueTermsData::GROUPS);
        self::assertSame(ChangeVenueTermsHandler::MAX_KINDS, VenueTermsData::MAX_KINDS);
        self::assertSame(ChangeVenueWeddingFactsHandler::GROUPS, VenueWeddingData::GROUPS);
    }

    public function test_the_create_form_builds_its_command(): void
    {
        $form = $this->forms->create(CreateVenueType::class, new CreateVenueData(), ['csrf_protection' => false]);
        $form->submit(['name' => 'Neue Scheune', 'capacityMax' => '120']);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        $command = $form->getData()->toCommand();
        self::assertInstanceOf(CreateVenue::class, $command);
        self::assertSame(['Neue Scheune', 120], [$command->name, $command->capacityMax]);

        $refused = $this->forms->create(CreateVenueType::class, new CreateVenueData(), ['csrf_protection' => false]);
        $refused->submit(['name' => '!!!', 'capacityMax' => '120']);
        self::assertFalse($refused->isValid());
    }

    public function test_the_filter_form_builds_its_filter(): void
    {
        $form = $this->forms->createNamed('', VenueFilterType::class, new VenueFilterData());
        $form->submit(['q' => 'zuerich', 'package' => 'premium', 'canton' => 'none', 'address' => 'missing', 'status' => 'incomplete', 'sort' => 'name'], false);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertEquals(new VenueListFilter('zuerich', 'incomplete', Package::Premium, 'none', true), $form->getData()->toFilter());

        $refused = $this->forms->createNamed('', VenueFilterType::class, new VenueFilterData());
        $refused->submit(['status' => 'deleted', 'canton' => 'xx'], false);
        self::assertFalse($refused->isValid());
        self::assertEquals(new VenueListFilter(), new VenueFilterData()->toFilter());
    }

    /**
     * Replaces values; a map (a locale's texts) is merged key by key, a list (chips) is replaced whole.
     *
     * @param array<string, mixed> $changes
     */
    private static function merge(mixed $values, array $changes): mixed
    {
        \assert(\is_array($values));
        foreach ($changes as $key => $change) {
            $values[$key] = \is_array($change) && !array_is_list($change) ? self::merge($values[$key] ?? [], $change) : $change;
        }

        return $values;
    }

    private function venue(string $shape): Venue
    {
        return match ($shape) {
            'full' => DetailVenues::full($this->em),
            'minimal' => DetailVenues::minimal(),
            'canton' => DetailVenues::inCantonOnly(),
            'region' => DetailVenues::inRegionOnly($this->em, 'Basel'),
            'priced' => DetailVenues::withPricesAndLists($this->em, DetailVenues::full($this->em)),
            'form cleanup' => DetailVenues::withFormCleanup($this->em, DetailVenues::full($this->em)),
            'paid parking' => DetailVenues::withFormCleanup($this->em, DetailVenues::full($this->em), parkingFree: false),
            'faq' => DetailVenues::withFaqEntries($this->em, DetailVenues::full($this->em)),
            'contact extras' => $this->withContactExtras(DetailVenues::full($this->em)),
            default => throw new \LogicException($shape),
        };
    }

    /** #96: `special` with a free kind, a salutation and further languages. */
    private function withContactExtras(Venue $venue): Venue
    {
        $venue->changeMainKind(VenueKind::Special);
        $venue->changeContactSalutation(ContactSalutation::Ms);
        $this->em->flush();
        $this->connection->executeStatement(
            "UPDATE venue_translations SET custom_kind = 'Zirkuszelt', languages_other = 'Portugiesisch' WHERE venue_id = ? AND locale = 'de'",
            [$venue->id()],
        );

        return $venue;
    }

    /** The Haupt-Art the Merkmale card asks for, so that a case fails for its own rule only. */
    private function withMainKind(Venue $venue): Venue
    {
        $venue->changeMainKind(VenueKind::Hall);
        $this->em->flush();

        return $venue;
    }

    /**
     * @param FormInterface<mixed> $form
     *
     * @return array<string, list<string>> field name ('' for the form) → message keys
     */
    private static function errors(FormInterface $form): array
    {
        $errors = [];
        foreach ($form->getErrors(true) as $error) {
            \assert($error instanceof FormError);
            $origin = $error->getOrigin();
            $errors[null === $origin || $origin->isRoot() ? '' : $origin->getName()][] = $error->getMessageTemplate();
        }

        return $errors;
    }

    private function edit(Venue $venue): VenueEdit
    {
        $edit = $this->query->find($venue->number());
        self::assertNotNull($edit);

        return $edit;
    }

    private function card(VenueCard $card, VenueEdit $edit): FormInterface
    {
        return $this->forms->createNamed($card->formName(), $card->formType(), $card->dataClass()::from($edit), [
            'venue' => $edit,
            'csrf_protection' => false,
        ]);
    }

    /**
     * What a browser would send for the rendered form: each field's value, a single checkbox only when checked,
     * the checked boxes and radios of an expanded choice, no button.
     */
    private static function values(FormView $view): mixed
    {
        if (\in_array('checkbox', $view->vars['block_prefixes'], true)) {
            return true === $view->vars['checked'] ? $view->vars['value'] : null;
        }
        if (!($view->vars['compound'] ?? false)) {
            return $view->vars['value'];
        }
        if (($view->vars['expanded'] ?? false) === true) {
            $checked = [];
            foreach ($view->children as $child) {
                if (true === $child->vars['checked']) {
                    $checked[] = $child->vars['value'];
                }
            }

            return true === $view->vars['multiple'] ? $checked : ($checked[0] ?? null);
        }

        $values = [];
        foreach ($view->children as $name => $child) {
            if (\in_array('button', $child->vars['block_prefixes'], true)) {
                continue;
            }
            $values[$name] = self::values($child);
        }

        return $values;
    }
}
