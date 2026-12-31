<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\ValueObject\FormAreas;
use App\Cms\ValueObject\VenueCard;
use App\Tests\Integration\Geo\ImportsTownDataset;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormView;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The Done-when test of #79 (R-14): the location form holds the fields of «Ausstattung» in its 15 areas.
 * `FormAreas` is held to a copy of the tab (tests/Fixtures/Cms/ausstattung.csv) area by area, every
 * registry path is looked up in the card forms the editor builds, and every value list of the tab is
 * compared with the choice labels of the field that holds it. The reverse check of #83 (D8 of #79) walks every
 * field of both editors' cards: each is a row of the tab or in ALLOWLIST with its reason.
 */
final class FormAreasTest extends KernelTestCase
{
    use BuildsEditorCardViews;
    use Factories;
    use ImportsTownDataset;

    private const string FIXTURE = __DIR__.'/../../Fixtures/Cms/ausstattung.csv';

    /** Nothing left: #83 and #85 (geo-auto) emptied their rows, «Häufige Fragen» is the card `faq` (Phase 7). */
    private const array PENDING = [];

    /** A value of the tab → the label the editor shows instead, because .claude/rules/i18n.md says "du", never ihr/euch. */
    private const array WORDING = [
        'Exklusiv (nur eure Hochzeit)' => 'Exklusiv (nur deine Hochzeit)',
    ];

    /**
     * Card fields that are no row of the tab: card value → [child path, or `<path>:<code>` for one choice → why].
     * A path covers everything under it. Add an entry only for what is truly not a venue fact of «Ausstattung».
     */
    private const array ALLOWLIST = [
        'basics' => [
            'slug' => 'the URL of the profile, staff only; no fact of the venue',
        ],
        'texts' => [
            'texts.de.metaDescription' => 'SEO snippet of the profile page; no fact of the venue',
        ],
        'address' => [
            'useTownCentre' => 'an action button (copy the town centre), stores nothing',
            'regions.de' => 'legacy free-text region, shown only without town and canton (#21); not in these views',
        ],
        'terms' => [
            'aperoLocation' => 'Mentor T-3/T-34 «Apéro-Location»; no form fact of «Ausstattung»',
        ],
        'google' => [
            'ratingHidden' => 'staff switch that hides the Google stars; no fact of the venue',
        ],
        'regions' => [
            'primary' => 'staff choice of the primary region among the assigned ones (#60)',
            'primaryLocked' => 'staff lock of the primary region (#60)',
        ],
        'package' => [
            'package' => 'the paid package, admin only; «Sichtbar ab Paket» is a column of the tab, no field',
            'award' => 'the award badge, admin only',
            'granted' => 'staff switch: the package was given, not bought (issue #23); no fact of the venue',
        ],
        'capacity' => [
            'capacityMin' => "/konto's own card for «Gäste Bankett min.», the same column as basics.capacityMin",
            'capacityIdealMin' => "/konto's own card for «Ideal für», the same column as basics.capacityIdealMin",
            'capacityIdealMax' => "/konto's own card for «Ideal für», the same column as basics.capacityIdealMax",
            'capacityMax' => "/konto's own card for «Gäste Bankett max.», the same column as basics.capacityMax",
        ],
        'team_note' => [
            'teamNote' => 'a card only /konto has (#96): the note to our team, no fact of the venue',
        ],
    ];

    private EntityManagerInterface $em;
    private Connection $connection;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
        $this->pushEditorRequest();
    }

    protected function tearDown(): void
    {
        $this->popEditorRequests();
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
        // A row with a blank reason drops out of the filter and fails the comparison.
        $withReason = array_filter(FormAreas::PENDING, static fn (array $pending): bool => '' !== $pending[1]);
        self::assertSame(self::PENDING, array_map(static fn (array $pending): int => $pending[0], $withReason));
    }

    public function test_every_card_field_has_a_row_in_the_tab(): void
    {
        $registered = [];
        foreach (FormAreas::FIELDS as $entries) {
            foreach ($entries as [, $target, $path]) {
                $registered[$target][$path] = true;
            }
        }
        foreach (self::ALLOWLIST as $card => $paths) {
            foreach ($paths as $path => $reason) {
                self::assertNotSame('', $reason, $card.' '.$path);
                self::assertArrayNotHasKey($path, $registered[$card] ?? [], $card.' '.$path.' is a row and allowlisted');
            }
        }
        $known = static fn (string $card, string $path): bool => isset($registered[$card][$path]) || \array_key_exists($path, self::ALLOWLIST[$card] ?? []);

        $orphans = [];
        foreach ($this->editorCardViews($this->em) as $editor => $views) {
            foreach ($views as $card => $view) {
                foreach (self::cardFields($view) as $path => $choices) {
                    // Row mechanics of a list card (position, remove) sit under its registered `rows`.
                    if (1 === preg_match('/(^|\.)rows\.\d+(\.|$)/', $path) && $known($card, 'rows')) {
                        continue;
                    }
                    if (self::coveredByPrefix($path, static fn (string $prefix): bool => $known($card, $prefix))) {
                        continue;
                    }
                    if (null === $choices) {
                        $orphans[] = \sprintf('%s %s %s', $editor, $card, $path);
                        continue;
                    }
                    // A chip group not registered whole: every code is its own row (`<group>:<code>`).
                    foreach ($choices as $code) {
                        if (!$known($card, $path.':'.$code)) {
                            $orphans[] = \sprintf('%s %s %s:%s', $editor, $card, $path, $code);
                        }
                    }
                }
            }
        }

        self::assertSame([], array_values(array_unique($orphans)), 'Card fields without a row of «Ausstattung» or an ALLOWLIST reason');
    }

    /** #96: the manager writes the note to our team, staff only read it. */
    public function test_only_the_manager_has_a_field_for_the_note_to_the_team(): void
    {
        $editors = [];
        foreach ($this->editorCardViews($this->em) as $editor => $views) {
            foreach ($views as $card => $view) {
                if (\array_key_exists('teamNote', self::cardFields($view))) {
                    $editors[] = [$editor, $card];
                }
            }
        }

        self::assertSame([['konto', 'team_note']], $editors);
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
            // A field edited by several children is compared on its first, the one its index link points to
            // (Lage: the chips, not the main-setting select); a page or one term holds no list.
            if ([] === $entries || str_starts_with($entries[0][1], FormAreas::PAGE) || str_contains($entries[0][2], ':')) {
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
            $values = array_map(static fn (string $value): string => self::WORDING[$value] ?? $value, $row['values']);
            sort($labels);
            sort($values);
            self::assertSame($values, $labels, $row['field']);
            ++$compared;
        }

        // Lage, Stil, Sprachen des Teams, Tischformen, Party möglich, Nutzung, Catering, Preisniveau.
        self::assertSame(8, $compared);
    }

    /**
     * @return array<string, FormView>
     */
    private function cardViews(): array
    {
        return $this->editorCardViews($this->em)['admin'];
    }

    /**
     * @param callable(string): bool $known
     */
    private static function coveredByPrefix(string $path, callable $known): bool
    {
        $prefix = '';
        foreach (explode('.', $path) as $name) {
            $prefix = '' === $prefix ? $name : $prefix.'.'.$name;
            if ($known($prefix)) {
                return true;
            }
        }

        return false;
    }

    private static function child(FormView $view, string $path, string $field): FormView
    {
        foreach (explode('.', $path) as $name) {
            self::assertArrayHasKey($name, $view->children, \sprintf('%s: no child "%s" in "%s"', $field, $name, $path));
            $view = $view->children[$name];
        }

        return $view;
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
        self::assertCount(99, $rows);

        return $rows;
    }
}
