<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\Form\VenueEditorForms;
use App\Cms\ReadModel\VenueEditQuery;
use App\Cms\ValueObject\FormAreas;
use App\Cms\ValueObject\VenueCard;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Venues\DetailVenues;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\ChoiceList\View\ChoiceGroupView;
use Symfony\Component\Form\ChoiceList\View\ChoiceView;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The Done-when test of #79 (R-14): the location form holds the fields of «Ausstattung» in its 15 areas.
 * `FormAreas` is held to a copy of the tab (tests/Fixtures/Cms/ausstattung.csv) area by area, every
 * registry path is looked up in the card forms the editor builds, and every value list of the tab is
 * compared with the choice labels of the field that holds it.
 */
final class FormAreasTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;

    private const string FIXTURE = __DIR__.'/../../Fixtures/Cms/ausstattung.csv';

    private EntityManagerInterface $em;
    private Connection $connection;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();

        // The card forms carry a CSRF token, which lives in the session.
        $request = Request::create('/admin/locations/1');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requests = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requests);
        $requests->push($request);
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

    public function test_every_area_holds_the_fields_of_the_tab(): void
    {
        $tab = self::tab();

        $areas = [];
        foreach ($tab as $row) {
            $areas[$row['area']] = $row['areaName'];
        }
        self::assertSame(FormAreas::AREAS, $areas);
        self::assertSame(array_keys(FormAreas::AREAS), array_keys(FormAreas::FIELDS));

        foreach (FormAreas::AREAS as $area => $name) {
            $expected = [];
            foreach ($tab as $row) {
                if ($row['area'] === $area) {
                    $expected[] = $row['field'];
                }
            }
            $registered = array_map(static fn (array $entry): string => $entry[0], FormAreas::FIELDS[$area]);
            $pending = array_values(array_intersect($expected, array_keys(FormAreas::PENDING)));
            $actual = array_values(array_unique([...$registered, ...$pending]));

            sort($expected);
            sort($actual);
            self::assertSame($expected, $actual, \sprintf('Area %d %s', $area, $name));
        }
    }

    public function test_the_registry_lists_its_fields_in_tab_order(): void
    {
        $order = array_flip(array_map(static fn (array $row): string => $row['field'], self::tab()));

        foreach (FormAreas::FIELDS as $area => $entries) {
            $positions = array_map(static fn (array $entry): int => $order[$entry[0]] ?? -1, $entries);
            $sorted = $positions;
            sort($sorted);
            self::assertSame($sorted, $positions, \sprintf('Area %d', $area));
        }
    }

    public function test_pending_and_registered_fields_do_not_overlap(): void
    {
        $registered = [];
        foreach (FormAreas::FIELDS as $entries) {
            foreach ($entries as [$field]) {
                $registered[] = $field;
            }
        }

        self::assertSame([], array_values(array_intersect(array_keys(FormAreas::PENDING), $registered)));
        foreach (FormAreas::PENDING as $field => [$cycle, $reason]) {
            self::assertContains($cycle, [83, 85], $field);
            self::assertNotSame('', $reason, $field);
        }
    }

    public function test_every_registry_path_is_a_field_of_its_card(): void
    {
        $views = $this->cardViews();
        $router = self::getContainer()->get(RouterInterface::class);
        self::assertInstanceOf(RouterInterface::class, $router);

        foreach (FormAreas::FIELDS as $entries) {
            foreach ($entries as [$field, $target, $path]) {
                if (str_starts_with($target, FormAreas::PAGE)) {
                    $route = substr($target, \strlen(FormAreas::PAGE));
                    self::assertNotNull($router->getRouteCollection()->get($route), $field.': '.$route);
                    continue;
                }
                $card = VenueCard::tryFrom($target);
                self::assertNotNull($card, $field.': '.$target);

                $childPath = explode(':', $path, 2)[0];
                $code = explode(':', $path, 2)[1] ?? null;
                $child = self::child($views[$card->value], $childPath, $field);
                if (null !== $code) {
                    self::assertTrue(self::isChoice($child), $field.': '.$childPath.' is not a choice field');
                    self::assertContains($code, array_keys(self::choiceLabels($child)), $field.': '.$path);
                }
            }
        }
    }

    public function test_the_value_lists_of_the_tab_are_the_choice_labels(): void
    {
        $views = $this->cardViews();
        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        $compared = 0;
        foreach (self::tab() as $row) {
            if (null === $row['values']) {
                continue;
            }
            $entries = array_values(array_filter(
                FormAreas::FIELDS[$row['area']],
                static fn (array $entry): bool => $entry[0] === $row['field'],
            ));
            // A field edited by several children (Sperrstunde: time, curfew yes/no, extendable yes/no) has no
            // one list to compare; a page holds no choice.
            if (1 !== \count($entries) || str_starts_with($entries[0][1], FormAreas::PAGE) || str_contains($entries[0][2], ':')) {
                continue;
            }
            $child = self::child($views[VenueCard::from($entries[0][1])->value], $entries[0][2], $row['field']);
            if (!self::isChoice($child)) {
                continue;
            }

            $labels = [];
            foreach (self::choiceLabels($child) as $label) {
                $labels[] = $label instanceof TranslatableInterface
                    ? $label->trans($translator, 'de')
                    : $translator->trans($label, [], self::choiceDomain($child), 'de');
            }
            $values = $row['values'];
            sort($labels);
            sort($values);
            self::assertSame($values, $labels, $row['field']);
            ++$compared;
        }

        // Lage, Stil, Tischformen, Party möglich, Preisniveau.
        self::assertSame(5, $compared);
    }

    /**
     * @return array<string, FormView>
     */
    private function cardViews(): array
    {
        $venue = DetailVenues::full($this->em);
        $query = self::getContainer()->get(VenueEditQuery::class);
        self::assertInstanceOf(VenueEditQuery::class, $query);
        $edit = $query->find($venue->number());
        self::assertNotNull($edit);
        self::assertArrayHasKey('de', $edit->translations);

        $forms = self::getContainer()->get(VenueEditorForms::class);
        self::assertInstanceOf(VenueEditorForms::class, $forms);

        return $forms->views($edit);
    }

    private static function child(FormView $view, string $path, string $field): FormView
    {
        foreach (explode('.', $path) as $name) {
            self::assertArrayHasKey($name, $view->children, \sprintf('%s: no child "%s" in "%s"', $field, $name, $path));
            $view = $view->children[$name];
        }

        return $view;
    }

    private static function isChoice(FormView $view): bool
    {
        return \in_array('choice', $view->vars['block_prefixes'], true);
    }

    /**
     * @return array<string, string|TranslatableInterface> choice value → label
     */
    private static function choiceLabels(FormView $view): array
    {
        $labels = [];
        foreach ($view->vars['choices'] as $choice) {
            foreach ($choice instanceof ChoiceGroupView ? $choice->choices : [$choice] as $option) {
                self::assertInstanceOf(ChoiceView::class, $option);
                $label = $option->label;
                self::assertTrue(\is_string($label) || $label instanceof TranslatableInterface);
                $labels[$option->value] = $label;
            }
        }

        return $labels;
    }

    private static function choiceDomain(FormView $view): string
    {
        $domain = $view->vars['choice_translation_domain'] ?? null;
        if (!\is_string($domain)) {
            $domain = $view->vars['translation_domain'] ?? null;
        }
        self::assertIsString($domain);

        return $domain;
    }

    /**
     * The field rows of the tab: area number and name (column A), field (B, without "*") and the values of D
     * when D lists them with " · " (the text after the first ", " is a comment, «» are quotes).
     *
     * @return list<array{area: int, areaName: string, field: string, values: ?list<string>}>
     */
    private static function tab(): array
    {
        $handle = fopen(self::FIXTURE, 'r');
        self::assertNotFalse($handle);
        $header = fgetcsv($handle, escape: '');
        self::assertSame(['Bereich', 'Feld', 'Typ', 'Werte / Optionen'], \array_slice((array) $header, 0, 4));

        $rows = [];
        while (false !== ($row = fgetcsv($handle, escape: ''))) {
            self::assertIsString($row[0] ?? null);
            self::assertIsString($row[1] ?? null);
            self::assertIsString($row[3] ?? null);
            self::assertMatchesRegularExpression('/^(\d+) (.+)$/', $row[0]);
            [$number, $name] = explode(' ', $row[0], 2);

            $values = null;
            if (str_contains($row[3], ' · ')) {
                $list = explode(', ', $row[3], 2)[0];
                $values = array_map(static fn (string $value): string => trim($value, ' «»'), explode(' · ', $list));
            }
            $rows[] = ['area' => (int) $number, 'areaName' => $name, 'field' => rtrim($row[1], '*'), 'values' => $values];
        }
        fclose($handle);
        self::assertCount(93, $rows);

        return $rows;
    }
}
