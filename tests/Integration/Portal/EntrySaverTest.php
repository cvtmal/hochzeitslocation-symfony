<?php

declare(strict_types=1);

namespace App\Tests\Integration\Portal;

use App\Cms\Form\ChangedFields;
use App\Cms\Form\VenueAddressData;
use App\Cms\Form\VenueBasicsData;
use App\Cms\Form\VenueCardData;
use App\Cms\Form\VenueTermsData;
use App\Cms\Form\VenueWeddingData;
use App\Cms\ReadModel\VenueEdit;
use App\Cms\ReadModel\VenueEditQuery;
use App\Cms\ValueObject\VenueCardSaveOutcome;
use App\Factory\PortalUserFactory;
use App\Portal\Command\CreateOwnLocation;
use App\Portal\Command\StartEntry;
use App\Portal\Entity\PortalUser;
use App\Portal\Form\EntryAddressData;
use App\Portal\Form\EntryAddressType;
use App\Portal\Form\EntryGuestsData;
use App\Portal\Form\EntryGuestsType;
use App\Portal\Form\EntryKindData;
use App\Portal\Form\EntryKindType;
use App\Portal\Form\EntrySaver;
use App\Portal\Form\EntryScreenData;
use App\Portal\Form\EntrySettingData;
use App\Portal\Form\EntrySettingType;
use App\Portal\ReadModel\EntryDraftQuery;
use App\Portal\ReadModel\EntryDraftView;
use App\Portal\ReadModel\SubmissionQuery;
use App\Portal\ValueObject\EntryAnswers;
use App\Portal\ValueObject\EntryScreen;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Http\SwisstopoSearchResponses;
use App\Venues\TownResolver;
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
    private const string TWIN_ID = '01990000-0000-7000-8000-000000000097';

    /**
     * @return iterable<string, array{class-string, class-string<EntryScreenData>, array<string, string>, EntryAnswers}>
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
     * @param class-string                  $type
     * @param class-string<EntryScreenData> $class
     * @param array<string, string>         $fields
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
     * @return iterable<string, array{class-string, class-string<EntryScreenData>, array<string, string>, string}>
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
     * @param class-string                  $type
     * @param class-string<EntryScreenData> $class
     * @param array<string, string>         $fields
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

    /**
     * @return iterable<string, array{class-string, class-string<EntryScreenData>, array<string, string>, list<string>}>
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
    }

    /**
     * @param class-string                  $type
     * @param class-string<EntryScreenData> $class
     * @param array<string, string>         $fields
     * @param list<string>                  $expected
     */
    #[DataProvider('changes')]
    public function test_a_screen_changes_only_its_own_fields_of_a_location(string $type, string $class, array $fields, array $expected): void
    {
        $before = $this->location();
        $audit = $this->auditRows();

        $outcome = $this->saver()->intoVenue($this->form($type, $class::fromVenue($before), $fields), $before, EntryScreen::Setting);

        self::assertSame(VenueCardSaveOutcome::Saved, $outcome);
        $after = $this->edit($before->header->number);
        $changed = [];
        foreach ([VenueBasicsData::class, VenueAddressData::class, VenueTermsData::class, VenueWeddingData::class] as $card) {
            $changed = [...$changed, ...ChangedFields::between($card::from($before), $card::from($after))];
        }
        self::assertEqualsCanonicalizing($expected, $changed);
        self::assertSame([] === $expected, $audit === $this->auditRows());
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

    public function test_the_lage_tiles_are_the_terms_of_the_group(): void
    {
        self::assertEqualsCanonicalizing(
            $this->connection->fetchFirstColumn("SELECT code FROM taxonomy_terms WHERE term_group = 'setting'"),
            EntrySettingType::CODES,
        );
    }

    /**
     * Villa, weitere Art Schloss, Lage See and Wald, a distance set by hand and a wedding fact.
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
        $this->change($number, $terms);
        $address = VenueAddressData::from($this->edit($number));
        $address->stationKm = '2.5';
        $address->stationName = 'Meilen';
        $this->change($number, $address);
        $wedding = VenueWeddingData::from($this->edit($number));
        $wedding->capacityStanding = 200;
        $this->change($number, $wedding);

        return $this->edit($number);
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
     * @param class-string          $type
     * @param array<string, string> $fields
     *
     * @return FormInterface<mixed>
     */
    private function form(string $type, EntryScreenData $data, array $fields): FormInterface
    {
        $factory = self::getContainer()->get(FormFactoryInterface::class);
        self::assertInstanceOf(FormFactoryInterface::class, $factory);

        return $factory->create($type, $data, ['csrf_protection' => false])->submit($fields);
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
