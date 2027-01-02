<?php

declare(strict_types=1);

namespace App\Tests\Integration\Portal;

use App\Cms\Form\ChangedFields;
use App\Cms\Form\VenueAddressData;
use App\Cms\Form\VenueBasicsData;
use App\Cms\Form\VenueBillingData;
use App\Cms\Form\VenueCardData;
use App\Cms\Form\VenueContactData;
use App\Cms\Form\VenueTermsData;
use App\Cms\Form\VenueTextsData;
use App\Cms\Form\VenueWeddingData;
use App\Cms\ReadModel\VenueEdit;
use App\Cms\ReadModel\VenueEditQuery;
use App\Cms\ValueObject\TriState;
use App\Cms\ValueObject\VenueCardSaveOutcome;
use App\Crm\ValueObject\PostalAddress;
use App\Factory\PortalUserFactory;
use App\Portal\Command\CreateOwnLocation;
use App\Portal\Command\StartEntry;
use App\Portal\Entity\PortalUser;
use App\Portal\Form\EntryAddressData;
use App\Portal\Form\EntryAddressType;
use App\Portal\Form\EntryContactData;
use App\Portal\Form\EntryContactType;
use App\Portal\Form\EntryGuestsData;
use App\Portal\Form\EntryGuestsType;
use App\Portal\Form\EntryKindData;
use App\Portal\Form\EntryKindType;
use App\Portal\Form\EntrySaver;
use App\Portal\Form\EntryScreenData;
use App\Portal\Form\EntrySettingData;
use App\Portal\Form\EntrySettingType;
use App\Portal\Form\EntryTermsData;
use App\Portal\Form\EntryTermsType;
use App\Portal\Form\EntryTextData;
use App\Portal\Form\EntryTextType;
use App\Portal\Form\SubmitLocationData;
use App\Portal\Form\SubmitLocationType;
use App\Portal\ReadModel\EntryDraftQuery;
use App\Portal\ReadModel\EntryDraftView;
use App\Portal\ReadModel\SubmissionQuery;
use App\Portal\ValueObject\EntryAnswers;
use App\Portal\ValueObject\EntryScreen;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Http\SwisstopoSearchResponses;
use App\Venues\TownResolver;
use App\Venues\ValueObject\ContactSalutation;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * One screen of the entry flow saved into a draft and into a filled location (#97).
 */
final class EntrySaverTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    private const array ADDRESS = ['name' => 'Seehaus', 'street' => 'Seestrasse 1', 'town' => '8706 Meilen'];
    private const array GUESTS = ['capacityMin' => '20', 'capacityIdealMin' => '60', 'capacityIdealMax' => '100', 'capacityMax' => '120', 'usage' => 'exclusive'];
    private const array FEATURES = [
        'amenity' => ['corkage', 'overnight', 'parking', 'dance_floor'],
        'surroundings' => ['garden'],
        'technology' => ['microphone'],
        'infrastructure' => ['wifi'],
    ];
    private const string SUMMARY = 'Eine Villa am See.';
    private const array CONTACT = ['salutation' => 'ms', 'contactPerson' => 'Anna Muster', 'inquiryEmail' => 'feste@example.com', 'phone' => '+41 44 123 45 67', 'website' => 'https://seehaus.example'];
    private const string TWIN_ID = '01990000-0000-7000-8000-000000000097';

    /**
     * @return iterable<string, array{class-string, class-string<EntryScreenData>, array<string, string|list<string>>, EntryAnswers}>
     */
    public static function screens(): iterable
    {
        yield 'Art' => [EntryKindType::class, EntryKindData::class, ['mainKind' => 'castle'], new EntryAnswers(kind: VenueKind::Castle)];
        yield 'Lage' => [EntrySettingType::class, EntrySettingData::class, ['mainSetting' => 'lake'], new EntryAnswers(setting: 'lake')];
        yield 'Adresse' => [EntryAddressType::class, EntryAddressData::class, self::ADDRESS, new EntryAnswers(name: 'Seehaus', street: 'Seestrasse 1', town: '8706 Meilen')];
        yield 'Gäste' => [EntryGuestsType::class, EntryGuestsData::class, self::GUESTS, new EntryAnswers(capacityMin: 20, capacityIdealMin: 60, capacityIdealMax: 100, capacityMax: 120, usage: 'exclusive')];
        yield 'nothing filled in' => [EntryAddressType::class, EntryAddressData::class, [], new EntryAnswers()];
    }

    /**
     * @param class-string                       $type
     * @param class-string<EntryScreenData>      $class
     * @param array<string, string|list<string>> $fields
     */
    #[DataProvider('screens')]
    public function test_a_screen_goes_into_the_draft(string $type, string $class, array $fields, EntryAnswers $expected): void
    {
        $manager = PortalUserFactory::createOne();
        $draft = $this->draft($manager);

        self::assertTrue($this->saver()->intoDraft($this->form($type, new $class(), $fields), $draft, $manager->id(), EntryScreen::Guests));

        $saved = $this->drafts()->find($draft->id, $manager->id());
        self::assertSame(EntryScreen::Guests, $saved?->screen);
        self::assertEquals($expected, $saved->answers);
    }

    /**
     * @return iterable<string, array{class-string, class-string<EntryScreenData>, array<string, string|list<string>>, string}>
     */
    public static function refusals(): iterable
    {
        yield 'ideal above the maximum' => [EntryGuestsType::class, EntryGuestsData::class, ['capacityIdealMax' => '130'] + self::GUESTS, 'capacityIdealMax'];
        yield 'half an ideal range' => [EntryGuestsType::class, EntryGuestsData::class, ['capacityIdealMin' => '60'], 'capacityIdealMax'];
        yield 'out of range' => [EntryGuestsType::class, EntryGuestsData::class, ['capacityMax' => '0'], 'capacityMax'];
        yield 'unknown town' => [EntryAddressType::class, EntryAddressData::class, ['town' => '9999 Nirgendwo'], 'town'];
        yield 'town without a ZIP' => [EntryAddressType::class, EntryAddressData::class, ['town' => 'Meilen'], 'town'];
        yield 'name without letters' => [EntryAddressType::class, EntryAddressData::class, ['name' => '!!!'], 'name'];
    }

    /**
     * @param class-string                       $type
     * @param class-string<EntryScreenData>      $class
     * @param array<string, string|list<string>> $fields
     */
    #[DataProvider('refusals')]
    public function test_wrong_input_is_refused_at_its_field_and_not_saved(string $type, string $class, array $fields, string $field): void
    {
        $manager = PortalUserFactory::createOne();
        $draft = $this->draft($manager);
        $form = $this->form($type, new $class(), $fields);

        self::assertFalse($this->saver()->intoDraft($form, $draft, $manager->id(), EntryScreen::Guests));

        self::assertCount(1, $form->get($field)->getErrors());
        self::assertEquals($draft, $this->drafts()->find($draft->id, $manager->id()));
    }

    public function test_the_canton_settles_an_ambiguous_town(): void
    {
        $this->connection->executeStatement(
            "INSERT INTO towns (id, canton_code, zip, name, slug, bfs_number, lat, lng, population) VALUES (?, 'ag', '8001', 'Zürich', 'zuerich-ag', 99001, 47.4, 8.1, 10)",
            [self::TWIN_ID],
        );
        $this->connection->executeStatement("INSERT INTO town_zips (zip, town_id) VALUES ('8001', ?)", [self::TWIN_ID]);
        $manager = PortalUserFactory::createOne();
        $draft = $this->draft($manager);

        $data = new EntryAddressData();
        $form = $this->form(EntryAddressType::class, $data, ['town' => '8001 Zürich']);
        self::assertFalse($this->saver()->intoDraft($form, $draft, $manager->id(), EntryScreen::Guests));
        self::assertTrue($data->askCanton);

        $form = $this->form(EntryAddressType::class, new EntryAddressData(), ['town' => '8001 Zürich', 'canton' => 'ag']);
        self::assertTrue($this->saver()->intoDraft($form, $draft, $manager->id(), EntryScreen::Guests));
    }

    public function test_a_canton_that_does_not_fit_is_ignored_for_an_unambiguous_town(): void
    {
        $manager = PortalUserFactory::createOne();
        $draft = $this->draft($manager);

        $form = $this->form(EntryAddressType::class, new EntryAddressData(), ['town' => '8706 Meilen', 'canton' => 'be']);
        self::assertTrue($this->saver()->intoDraft($form, $draft, $manager->id(), EntryScreen::Guests));

        $answers = $this->drafts()->find($draft->id, $manager->id())->answers ?? self::fail('The draft exists.');
        self::assertNotNull($answers->town);
        $number = $this->bus()->dispatch(new CreateOwnLocation($manager->id(), 'Seehaus', 120, $answers->town, $answers->canton?->value))->last(HandledStamp::class)?->getResult();
        self::assertSame('zh', $this->connection->fetchOne('SELECT canton_code FROM venues WHERE number = ?', [$number]));
    }

    /**
     * @return iterable<string, array{class-string, class-string<EntryScreenData>, array<string, string|list<string>>, list<string>, 4?: array<string, mixed>}>
     */
    public static function changes(): iterable
    {
        $address = ['name' => 'Seehaus Meilen'] + self::ADDRESS;

        yield 'a weitere Art becomes the Haupt-Art' => [EntryKindType::class, EntryKindData::class, ['mainKind' => 'castle'], ['mainKind', 'terms.kind']];
        yield 'another Lage' => [EntrySettingType::class, EntrySettingData::class, ['mainSetting' => 'city'], ['mainSetting', 'terms.setting']];
        yield 'a new name' => [EntryAddressType::class, EntryAddressData::class, self::ADDRESS, ['name', 'slug']];
        yield 'no street any more' => [EntryAddressType::class, EntryAddressData::class, ['street' => ''] + $address, ['street']];
        yield 'numbers and usage' => [EntryGuestsType::class, EntryGuestsData::class, ['capacityMin' => '30', 'usage' => ''] + self::GUESTS, ['capacityMin', 'usage']];
        yield 'nothing: Art' => [EntryKindType::class, EntryKindData::class, ['mainKind' => 'villa'], []];
        yield 'nothing: Lage' => [EntrySettingType::class, EntrySettingData::class, ['mainSetting' => 'lake'], []];
        yield 'nothing: Adresse' => [EntryAddressType::class, EntryAddressData::class, $address, []];
        yield 'nothing: Gäste' => [EntryGuestsType::class, EntryGuestsData::class, self::GUESTS, []];

        $features = [TermGroup::Amenity, TermGroup::Surroundings, TermGroup::Technology, TermGroup::Infrastructure];
        $numbers = ['terms.amenity', 'corkageChf', 'overnightRooms', 'parkingSpaces', 'parkingFree'];

        yield 'another Trauung' => self::chips(['ceremony' => ['chapel', 'civil_ceremony']], ['terms.ceremony'], TermGroup::Ceremony);
        yield 'Ausstattung on both cards' => self::chips(['amenity' => ['corkage', 'overnight', 'parking', 'tent'], 'technology' => []] + self::FEATURES, ['terms.amenity', 'terms.technology'], ...$features);
        yield 'a tick takes its number along' => self::chips(['amenity' => ['dance_floor']] + self::FEATURES, $numbers, ...$features);
        yield 'other Essen' => self::chips(['dining' => ['vegan', 'halal']], ['terms.dining'], TermGroup::Dining);
        yield 'another Stil' => self::chips(['style' => ['romantic', 'elegant', 'modern']], ['terms.style'], TermGroup::Style);
        yield 'another Text' => [EntryTextType::class, EntryTextData::class, ['summary' => 'Ein Haus am See.'], ['texts.de.summary']];
        yield 'no Trauung' => self::chips([], ['terms.ceremony'], TermGroup::Ceremony);
        yield 'no Ausstattung' => self::chips([], [...$numbers, 'terms.surroundings', 'terms.technology', 'terms.infrastructure'], ...$features);
        yield 'no Essen' => self::chips([], ['terms.dining'], TermGroup::Dining);
        yield 'no Stil' => self::chips([], ['terms.style'], TermGroup::Style);
        yield 'no Text' => [EntryTextType::class, EntryTextData::class, ['summary' => ''], ['texts.de.summary']];
        yield 'nothing: Trauung' => self::chips(['ceremony' => ['civil_ceremony']], [], TermGroup::Ceremony);
        yield 'nothing: Ausstattung' => self::chips(self::FEATURES, [], ...$features);
        yield 'nothing: Essen' => self::chips(['dining' => ['vegan']], [], TermGroup::Dining);
        yield 'nothing: Stil' => self::chips(['style' => ['romantic', 'elegant']], [], TermGroup::Style);
        yield 'nothing: Text' => [EntryTextType::class, EntryTextData::class, ['summary' => self::SUMMARY], []];
        yield 'nothing: Kontakt' => [EntryContactType::class, EntryContactData::class, self::CONTACT, []];
    }

    /**
     * @param array<string, list<string>> $fields
     * @param list<string>                $expected
     *
     * @return array{class-string, class-string<EntryScreenData>, array<string, list<string>>, list<string>, array<string, mixed>}
     */
    private static function chips(array $fields, array $expected, TermGroup ...$groups): array
    {
        return [EntryTermsType::class, EntryTermsData::class, $fields, $expected, ['groups' => $groups]];
    }

    /**
     * @param class-string                       $type
     * @param class-string<EntryScreenData>      $class
     * @param array<string, string|list<string>> $fields
     * @param list<string>                       $expected
     * @param array<string, mixed>               $options
     */
    #[DataProvider('changes')]
    public function test_a_screen_changes_only_its_own_fields_of_a_location(string $type, string $class, array $fields, array $expected, array $options = []): void
    {
        $before = $this->location();
        $this->connection->executeStatement("UPDATE venues SET cms_edited_at = '2026-01-01 12:00:00+00' WHERE number = ?", [$before->header->number]);
        $audit = $this->auditRows();
        $editedAt = $this->cmsEditedAt($before->header->number);

        $outcome = $this->saver()->intoVenue($this->form($type, $class::fromVenue($before), $fields, $options), $before, EntryScreen::Setting);

        self::assertSame(VenueCardSaveOutcome::Saved, $outcome);
        $after = $this->edit($before->header->number);
        $changed = [];
        foreach ([VenueBasicsData::class, VenueAddressData::class, VenueTermsData::class, VenueWeddingData::class, VenueTextsData::class, VenueContactData::class] as $card) {
            $changed = [...$changed, ...ChangedFields::between($card::from($before), $card::from($after))];
        }
        self::assertEqualsCanonicalizing($expected, $changed);
        self::assertSame([] === $expected, $audit === $this->auditRows());
        self::assertSame([] === $expected, $editedAt === $this->cmsEditedAt($before->header->number));
        self::assertSame(EntryScreen::Setting, (new SubmissionQuery($this->connection))->currentScreen($after->header->id));
    }

    /**
     * @return iterable<string, array{VenueKind, string|null}>
     */
    public static function freeKinds(): iterable
    {
        yield 'another Haupt-Art drops it' => [VenueKind::Castle, null];
        yield '«Besondere Location» keeps it' => [VenueKind::Special, 'Baumhaus'];
    }

    #[DataProvider('freeKinds')]
    public function test_the_free_kind_goes_with_besondere_location_only(VenueKind $chosen, ?string $expected): void
    {
        $number = $this->location()->header->number;
        $terms = VenueTermsData::from($this->edit($number));
        $terms->mainKind = VenueKind::Special;
        $terms->texts['de']->customKind = 'Baumhaus';
        $this->change($number, $terms);
        $before = $this->edit($number);
        self::assertSame('Baumhaus', $before->translations['de']->customKind);

        $form = $this->form(EntryKindType::class, EntryKindData::fromVenue($before), ['mainKind' => $chosen->value]);
        $outcome = $this->saver()->intoVenue($form, $before, null);

        self::assertSame(VenueCardSaveOutcome::Saved, $outcome, (string) $form->getErrors(true));
        $after = $this->edit($number);
        self::assertSame($chosen, $after->mainKind);
        self::assertSame($expected, $after->translations['de']->customKind);
    }

    public function test_the_old_main_setting_leaves_and_the_others_stay(): void
    {
        $before = $this->location();

        $this->saver()->intoVenue($this->form(EntrySettingType::class, EntrySettingData::fromVenue($before), ['mainSetting' => 'city']), $before, null);

        $terms = $this->edit($before->header->number)->terms['setting'];
        self::assertEqualsCanonicalizing(['forest', 'city'], $terms);
    }

    public function test_a_location_keeps_its_name_town_and_maximum(): void
    {
        $edit = $this->location();
        $address = $this->form(EntryAddressType::class, EntryAddressData::fromVenue($edit), []);
        $guests = $this->form(EntryGuestsType::class, EntryGuestsData::fromVenue($edit), []);

        self::assertSame(VenueCardSaveOutcome::Invalid, $this->saver()->intoVenue($address, $edit, null));
        self::assertSame(VenueCardSaveOutcome::Invalid, $this->saver()->intoVenue($guests, $edit, null));

        foreach ([$address->get('name'), $address->get('town'), $guests->get('capacityMax')] as $field) {
            self::assertStringContainsString('Name, Ort und «Höchstens» brauchen wir, damit es weitergeht.', (string) $field->getErrors());
        }
    }

    public function test_a_fourth_stil_word_is_refused(): void
    {
        $before = $this->location();
        $form = $this->styleForm($before, ['romantic', 'elegant', 'modern', 'boho']);

        self::assertSame(VenueCardSaveOutcome::Invalid, $this->saver()->intoVenue($form, $before, null));

        self::assertCount(1, $form->getErrors(true));
        self::assertStringContainsString('Wähle höchstens drei Wörter. Bitte eines abwählen.', (string) $form->get('style')->getErrors());
        self::assertEquals($before, $this->edit($before->header->number));
    }

    public function test_a_location_with_four_stil_words_is_refused_only_on_the_stil_screen(): void
    {
        $number = $this->location()->header->number;
        $terms = VenueTermsData::from($this->edit($number));
        $terms->terms['style'] = ['romantic', 'elegant', 'modern', 'boho'];
        $this->change($number, $terms);
        $edit = $this->edit($number);

        $ceremony = $this->form(EntryTermsType::class, EntryTermsData::fromVenue($edit), ['ceremony' => ['chapel']], ['groups' => [TermGroup::Ceremony]]);

        self::assertSame(VenueCardSaveOutcome::Invalid, $this->saver()->intoVenue($this->styleForm($edit, $edit->terms['style']), $edit, null));
        self::assertSame(VenueCardSaveOutcome::Saved, $this->saver()->intoVenue($ceremony, $edit, null));

        $edit = $this->edit($number);
        self::assertCount(4, $edit->terms['style']);
        self::assertSame(VenueCardSaveOutcome::Saved, $this->saver()->intoVenue($this->styleForm($edit, ['romantic', 'elegant', 'boho']), $edit, null));
        self::assertCount(3, $this->edit($number)->terms['style']);
    }

    public function test_a_text_of_more_than_160_characters_is_refused(): void
    {
        $edit = $this->location();
        $form = $this->form(EntryTextType::class, EntryTextData::fromVenue($edit), ['summary' => str_repeat('a', 161)]);

        self::assertSame(VenueCardSaveOutcome::Invalid, $this->saver()->intoVenue($form, $edit, null));
        self::assertCount(1, $form->get('summary')->getErrors());
    }

    public function test_the_order_stores_company_and_address_as_the_crm_reads_them(): void
    {
        $before = $this->location();
        $billing = SubmitLocationData::fromVenue($before)->billing;
        self::assertNotNull($billing);
        self::assertSame([null, 'Seestrasse 1', '8706', 'Meilen'], [$billing->company, $billing->street, $billing->postcode, $billing->town]);

        $form = $this->orderForm($before, ['company' => 'Seehaus AG', 'street' => 'Bahnhofstrasse 12', 'postcode' => '8001', 'town' => 'Zürich']);
        self::assertSame(VenueCardSaveOutcome::Saved, $this->saver()->intoVenue($form, $before, EntryScreen::Overview), (string) $form->getErrors(true));

        $after = $this->edit($before->header->number);
        self::assertSame(['Seehaus AG', 'Bahnhofstrasse 12, 8001 Zürich'], [$after->legalName, $after->billingAddress]);
        $address = PostalAddress::parse((string) $after->billingAddress);
        self::assertNotNull($address);
        self::assertSame(['Bahnhofstrasse 12', '8001', 'Zürich'], [$address->street, $address->postcode, $address->city]);
    }

    public function test_an_order_to_the_stored_address_writes_nothing_and_keeps_its_first_line(): void
    {
        $number = $this->location()->header->number;
        $stored = "Buchhaltung, Frau Meier\nBahnhofstrasse 12\n8001 Zürich";
        $card = VenueBillingData::from($this->edit($number));
        $card->legalName = 'Seehaus AG';
        $card->billingAddress = $stored;
        $this->change($number, $card);
        $before = $this->edit($number);
        $audit = $this->auditRows();

        $fields = ['company' => 'Seehaus AG', 'street' => 'Bahnhofstrasse 12', 'postcode' => '8001', 'town' => 'Zürich'];
        self::assertSame(VenueCardSaveOutcome::Saved, $this->saver()->intoVenue($this->orderForm($before, $fields), $before, EntryScreen::Overview));
        self::assertSame($audit, $this->auditRows());

        $form = $this->orderForm($before, ['company' => 'Seehaus GmbH'] + $fields);
        self::assertSame(VenueCardSaveOutcome::Saved, $this->saver()->intoVenue($form, $before, EntryScreen::Overview));
        $after = $this->edit($number);
        self::assertSame(['Seehaus GmbH', $stored], [$after->legalName, $after->billingAddress]);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function refusedOrders(): iterable
    {
        yield 'no company' => ['company', ' ', 'Das brauchen wir für die Rechnung.'];
        yield 'no town' => ['town', '', 'Das brauchen wir für die Rechnung.'];
        yield 'a comma in the street' => ['street', 'Seestrasse 1, Postfach', 'Bitte ohne Komma eingeben.'];
        yield 'a comma in the town' => ['town', 'Meilen, Schweiz', 'Bitte ohne Komma eingeben.'];
        yield 'a postcode of three digits' => ['postcode', '870', 'Bitte eine Postleitzahl aus 4 oder 5 Ziffern eingeben'];
        yield 'a long company' => ['company', str_repeat('a', 151), 'Bitte höchstens 150 Zeichen eingeben.'];
    }

    #[DataProvider('refusedOrders')]
    public function test_an_order_without_a_usable_address_is_refused(string $field, string $value, string $message): void
    {
        $edit = $this->location();
        $form = $this->orderForm($edit, [$field => $value] + ['company' => 'Seehaus AG', 'street' => 'Seestrasse 1', 'postcode' => '8706', 'town' => 'Meilen']);

        self::assertSame(VenueCardSaveOutcome::Invalid, $this->saver()->intoVenue($form, $edit, null));
        self::assertStringContainsString($message, (string) $form->get('billing')->get($field)->getErrors());
        self::assertNull($this->edit($edit->header->number)->billingAddress);
    }

    public function test_the_lage_tiles_are_the_terms_of_the_group(): void
    {
        self::assertEqualsCanonicalizing(
            $this->connection->fetchFirstColumn("SELECT code FROM taxonomy_terms WHERE term_group = 'setting'"),
            EntrySettingType::CODES,
        );
    }

    /**
     * Villa, weitere Art Schloss, Lage See and Wald, a distance set by hand, wedding facts, ticks on every chip screen,
     * the three numbers behind a tick, and texts with a meta description no screen shows.
     */
    private function location(): VenueEdit
    {
        SwisstopoSearchResponses::reset();
        $number = $this->bus()->dispatch(new CreateOwnLocation(
            PortalUserFactory::createOne()->id(),
            'Seehaus Meilen',
            120,
            '8706 Meilen',
            street: 'Seestrasse 1',
            mainKind: VenueKind::Villa,
            setting: 'lake',
            capacityMin: 20,
            capacityIdealMin: 60,
            capacityIdealMax: 100,
            usage: 'exclusive',
        ))->last(HandledStamp::class)?->getResult();
        self::assertIsInt($number);

        $terms = VenueTermsData::from($this->edit($number));
        $terms->terms['kind'] = ['castle'];
        $terms->terms['setting'] = ['lake', 'forest'];
        $terms->terms['style'] = ['romantic', 'elegant'];
        $terms->terms = array_replace($terms->terms, array_intersect_key(self::FEATURES, $terms->terms));
        $this->change($number, $terms);
        $address = VenueAddressData::from($this->edit($number));
        $address->stationKm = '2.5';
        $address->stationName = 'Meilen';
        $this->change($number, $address);
        $wedding = VenueWeddingData::from($this->edit($number));
        $wedding->capacityStanding = 200;
        $wedding->terms['ceremony'] = ['civil_ceremony'];
        $wedding->terms['amenity'] = self::FEATURES['amenity'];
        $wedding->terms['dining'] = ['vegan'];
        $wedding->corkageChf = 25;
        $wedding->overnightRooms = 12;
        $wedding->parkingSpaces = 40;
        $wedding->parkingFree = TriState::Yes;
        $this->change($number, $wedding);
        $texts = VenueTextsData::from($this->edit($number));
        $texts->texts['de']->summary = self::SUMMARY;
        $texts->texts['de']->description = 'Die Villa steht seit 1890 am See.';
        $texts->texts['de']->metaDescription = 'Von früher.';
        $this->change($number, $texts);
        $contact = VenueContactData::from($this->edit($number));
        $contact->salutation = ContactSalutation::Ms;
        $contact->contactPerson = self::CONTACT['contactPerson'];
        $contact->inquiryEmail = self::CONTACT['inquiryEmail'];
        $contact->phone = '+41441234567';
        $contact->website = self::CONTACT['website'];
        $contact->instagram = 'https://www.instagram.com/seehaus/';
        $this->change($number, $contact);

        return $this->edit($number);
    }

    /**
     * @param array<string, string> $billing
     *
     * @return FormInterface<mixed>
     */
    private function orderForm(VenueEdit $edit, array $billing): FormInterface
    {
        return $this->form(SubmitLocationType::class, SubmitLocationData::fromVenue($edit), ['rights' => '1', 'amount' => '32500', 'billing' => $billing], ['order' => true]);
    }

    private function change(int $number, VenueCardData $card): void
    {
        $edit = $this->edit($number);
        $this->bus()->dispatch($card->toCommand($number, $edit, ChangedFields::between($card::from($edit), $card)));
    }

    private function edit(int $number): VenueEdit
    {
        return $this->edits()->find($number) ?? self::fail('The location exists.');
    }

    private function draft(PortalUser $manager): EntryDraftView
    {
        $id = $this->bus()->dispatch(new StartEntry($manager->id()))->last(HandledStamp::class)?->getResult();
        self::assertIsString($id);

        return $this->drafts()->find($id, $manager->id()) ?? self::fail('The draft exists.');
    }

    /**
     * @param class-string                                             $type
     * @param array<string, string|list<string>|array<string, string>> $fields
     * @param array<string, mixed>                                     $options
     *
     * @return FormInterface<mixed>
     */
    private function form(string $type, EntryScreenData $data, array $fields, array $options = []): FormInterface
    {
        $factory = self::getContainer()->get(FormFactoryInterface::class);
        self::assertInstanceOf(FormFactoryInterface::class, $factory);

        return $factory->create($type, $data, ['csrf_protection' => false] + $options)->submit($fields);
    }

    /**
     * @param list<string> $words
     *
     * @return FormInterface<mixed>
     */
    private function styleForm(VenueEdit $edit, array $words): FormInterface
    {
        return $this->form(EntryTermsType::class, EntryTermsData::fromVenue($edit), ['style' => $words], ['groups' => [TermGroup::Style]]);
    }

    private function cmsEditedAt(int $number): mixed
    {
        return $this->connection->fetchOne('SELECT cms_edited_at FROM venues WHERE number = ?', [$number]);
    }

    private function auditRows(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM admin_audit_log');
    }

    private function drafts(): EntryDraftQuery
    {
        return new EntryDraftQuery($this->connection);
    }

    private function edits(): VenueEditQuery
    {
        $edits = self::getContainer()->get(VenueEditQuery::class);
        self::assertInstanceOf(VenueEditQuery::class, $edits);

        return $edits;
    }

    private function saver(): EntrySaver
    {
        $towns = self::getContainer()->get(TownResolver::class);
        self::assertInstanceOf(TownResolver::class, $towns);
        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        return new EntrySaver($this->bus(), $this->edits(), $towns, $translator);
    }

    private function bus(): MessageBusInterface
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus;
    }
}
