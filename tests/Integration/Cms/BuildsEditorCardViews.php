<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\Form\VenueEditorForms;
use App\Cms\ReadModel\VenueEditQuery;
use App\Portal\Form\LocationForms;
use App\Tests\Support\Venues\DetailVenues;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\ChoiceList\View\ChoiceGroupView;
use Symfony\Component\Form\ChoiceList\View\ChoiceView;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The card forms of both location editors, staff's (/admin, `VenueEditorForms`) and the manager's (/konto,
 * `LocationForms`), built for `DetailVenues::full()`, and their fields flattened to dotted child paths.
 * Use in a KernelTestCase that imports the towns; call `pushEditorRequest()` in setUp and `popEditorRequests()`
 * in tearDown, because the cards carry a CSRF token and the CleanText extension reads an /admin request.
 */
trait BuildsEditorCardViews
{
    /** Children of every card that hold no field: the stale token and the CSRF token. */
    private const array TECHNICAL_CHILDREN = ['loadedAt', '_token'];

    private function pushEditorRequest(): void
    {
        $request = Request::create('/admin/locations/1');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requests = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requests);
        $requests->push($request);
    }

    private function popEditorRequests(): void
    {
        $requests = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requests);
        while (null !== $requests->pop()) {
            // Leave no request behind for the next test.
        }
    }

    /**
     * @return array{admin: array<string, FormView>, konto: array<string, FormView>} editor → card value → view
     */
    private function editorCardViews(EntityManagerInterface $em): array
    {
        $venue = DetailVenues::full($em);
        $query = self::getContainer()->get(VenueEditQuery::class);
        self::assertInstanceOf(VenueEditQuery::class, $query);
        $edit = $query->find($venue->number());
        self::assertNotNull($edit);
        self::assertArrayHasKey('de', $edit->translations);

        $staff = self::getContainer()->get(VenueEditorForms::class);
        self::assertInstanceOf(VenueEditorForms::class, $staff);
        $managers = self::getContainer()->get(LocationForms::class);
        self::assertInstanceOf(LocationForms::class, $managers);

        return ['admin' => $staff->views($edit), 'konto' => $managers->views($edit)];
    }

    /**
     * Every field of a card: dotted child path → its choice values (a choice field is one field, its expanded
     * radios and checkboxes are not walked) or null for any other field. Containers are walked, the stale and
     * CSRF tokens skipped.
     *
     * @return array<string, ?list<string>>
     */
    private static function cardFields(FormView $view, string $prefix = ''): array
    {
        $fields = [];
        foreach ($view->children as $name => $child) {
            $name = (string) $name;
            if ('' === $prefix && \in_array($name, self::TECHNICAL_CHILDREN, true)) {
                continue;
            }
            $path = '' === $prefix ? $name : $prefix.'.'.$name;
            if (self::isChoice($child)) {
                $fields[$path] = array_map('strval', array_keys(self::choiceLabels($child)));
            } elseif ([] !== $child->children) {
                $fields += self::cardFields($child, $path);
            } else {
                $fields[$path] = null;
            }
        }

        return $fields;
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
}
