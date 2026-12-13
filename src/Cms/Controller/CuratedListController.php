<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Cms\Command\AddCuratedListEntry;
use App\Cms\Command\RemoveCuratedListEntry;
use App\Cms\Command\ReorderCuratedList;
use App\Cms\Exception\ContentTooLong;
use App\Cms\Exception\CuratedListEntryNotFound;
use App\Cms\Exception\CuratedListEntryStale;
use App\Cms\Exception\CuratedListStale;
use App\Cms\Exception\CuratedVenueNotFound;
use App\Cms\Exception\VenueAlreadyCurated;
use App\Cms\Form\CuratedListAddData;
use App\Cms\Form\CuratedListAddType;
use App\Cms\Form\CuratedListEntryData;
use App\Cms\Form\CuratedListEntryType;
use App\Cms\ReadModel\CuratedListAdminQuery;
use App\Cms\ReadModel\CuratedListAdminRow;
use App\Cms\ReadModel\CuratedListEntryEdit;
use App\Cms\ValueObject\CmsFlash;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die schönsten (#81): the hand-ordered list of `/die-schoensten-hochzeitslocations`. A server
 * page without JavaScript beyond the combobox and the Markdown preview: the list reorders by
 * move buttons (one POST route per direction) and removes through a confirm dialog; the add
 * card takes a venue and its text; each entry's text has its own page with the stale token.
 * Every write is POST → 303 → GET with a flash; invalid input is a 422 with the values kept, a
 * stale save a 409.
 *
 * The move and remove forms carry the token `cms_curated_list`. A missing or wrong one changes
 * nothing and flashes `flash.action_failed`, as the Dokumente tab does.
 */
#[IsGranted('ROLE_EDITOR')]
#[Route('/admin/die-schoensten', requirements: ['id' => Requirement::UUID], options: [LocalizedRoutes::UNLOCALIZED => true])]
final class CuratedListController extends AbstractController
{
    public const string CSRF_ID = 'cms_curated_list';

    public function __construct(
        private readonly CuratedListAdminQuery $entries,
        private readonly MessageBusInterface $commandBus,
        private readonly TranslatorInterface $translator,
        #[Autowire('%landing.min_venues%')]
        private readonly int $minVenues,
    ) {
    }

    #[Route('', name: 'admin_curated_list', methods: ['GET'])]
    public function index(): Response
    {
        return $this->renderList($this->addForm());
    }

    #[Route('/neu', name: 'admin_curated_list_add', methods: ['POST'])]
    public function add(Request $request): Response
    {
        $form = $this->addForm();
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->renderList($form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $data = $form->getData();
        \assert($data instanceof CuratedListAddData);
        try {
            $id = $this->commandBus->dispatch(new AddCuratedListEntry((string) $data->venue, (string) $data->text))->last(HandledStamp::class)?->getResult();
        } catch (HandlerFailedException $failure) {
            $error = match (true) {
                [] !== $failure->getWrappedExceptions(VenueAlreadyCurated::class) => ['venue', 'curated.error.already_listed'],
                [] !== $failure->getWrappedExceptions(CuratedVenueNotFound::class) => ['venue', 'curated.error.venue_unknown'],
                [] !== $failure->getWrappedExceptions(ContentTooLong::class) => ['text', 'curated.error.too_long'],
                default => throw $failure,
            };
            $form->get($error[0])->addError(new FormError($this->translator->trans($error[1], ['limit' => CuratedListAddData::MAX_TEXT_LENGTH], 'cms')));

            return $this->renderList($form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        \assert(\is_string($id));

        $this->addFlash('success', CmsFlash::message('curated.flash.added', ['name' => $this->entries->entry($id)->venueName ?? '']));

        return $this->backToList();
    }

    #[Route('/{id}', name: 'admin_curated_list_edit', methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request): Response
    {
        $entry = $this->entries->entry($id) ?? throw $this->createNotFoundException();
        $data = CuratedListEntryData::from($entry);
        $form = $this->createForm(CuratedListEntryType::class, $data);
        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            return $this->renderEdit($entry, $form, $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
        }
        if (!$form->isValid()) {
            return $this->renderEdit($entry, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (trim((string) $data->text) === trim($entry->text)) {
            $this->addFlash('success', CmsFlash::message('curated.flash.unchanged', ['name' => $entry->venueName]));

            return $this->backToList();
        }

        try {
            $this->commandBus->dispatch($data->toCommand($id));
        } catch (HandlerFailedException $failure) {
            $this->rethrowNotFound($failure);
            if ([] !== $failure->getWrappedExceptions(CuratedListEntryStale::class)) {
                $form->addError(new FormError($this->translator->trans('text.error.stale', [], 'cms')));

                return $this->renderEdit($entry, $form, Response::HTTP_CONFLICT, stale: true);
            }
            if ([] === $failure->getWrappedExceptions(ContentTooLong::class)) {
                throw $failure;
            }
            $form->get('text')->addError(new FormError($this->translator->trans('curated.error.too_long', ['limit' => CuratedListAddData::MAX_TEXT_LENGTH], 'cms')));

            return $this->renderEdit($entry, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->addFlash('success', CmsFlash::message('curated.flash.saved', ['name' => $entry->venueName]));

        return $this->backToList();
    }

    #[Route('/{id}/nach-oben', name: 'admin_curated_list_up', methods: ['POST'])]
    public function up(string $id, Request $request): Response
    {
        return $this->move($id, -1, $request);
    }

    #[Route('/{id}/nach-unten', name: 'admin_curated_list_down', methods: ['POST'])]
    public function down(string $id, Request $request): Response
    {
        return $this->move($id, 1, $request);
    }

    #[Route('/{id}/entfernen', name: 'admin_curated_list_remove', methods: ['POST'])]
    public function remove(string $id, Request $request): Response
    {
        $entry = $this->entries->entry($id) ?? throw $this->createNotFoundException();
        if (!$this->tokenIsValid($request)) {
            return $this->backToList();
        }

        try {
            $this->commandBus->dispatch(new RemoveCuratedListEntry($id));
        } catch (HandlerFailedException $failure) {
            $this->rethrowNotFound($failure);

            throw $failure;
        }
        $this->addFlash('success', CmsFlash::message('curated.flash.removed', ['name' => $entry->venueName]));

        return $this->backToList();
    }

    /**
     * Swaps the entry with its neighbour and sends the whole order; a move past either end is a
     * no-op, as the list renders those buttons `aria-disabled`.
     */
    private function move(string $id, int $step, Request $request): Response
    {
        $rows = $this->entries->rows();
        $ids = array_map(static fn (CuratedListAdminRow $row): string => $row->id, $rows);
        $index = array_search($id, $ids, true);
        if (false === $index) {
            throw $this->createNotFoundException();
        }
        if (!$this->tokenIsValid($request)) {
            return $this->backToList();
        }

        $target = $index + $step;
        if (!isset($ids[$target])) {
            return $this->backToList();
        }
        [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];

        try {
            $this->commandBus->dispatch(new ReorderCuratedList(array_values($ids)));
        } catch (HandlerFailedException $failure) {
            if ([] === $failure->getWrappedExceptions(CuratedListStale::class)) {
                throw $failure;
            }
            $this->addFlash('error', CmsFlash::message('curated.error.list_stale'));

            return $this->backToList();
        }
        $this->addFlash('success', CmsFlash::message('curated.flash.moved', ['name' => $rows[$index]->venueName, 'position' => $target + 1]));

        return $this->backToList();
    }

    /**
     * @return FormInterface<mixed>
     */
    private function addForm(): FormInterface
    {
        return $this->createForm(CuratedListAddType::class, new CuratedListAddData(), [
            'action' => $this->generateUrl('admin_curated_list_add'),
            'venue_url' => $this->generateUrl('admin_api_cms_curated_venues'),
        ]);
    }

    private function tokenIsValid(Request $request): bool
    {
        if ($this->isCsrfTokenValid(self::CSRF_ID, $request->getPayload()->getString('_token'))) {
            return true;
        }
        $this->addFlash('error', 'flash.action_failed');

        return false;
    }

    private function rethrowNotFound(HandlerFailedException $failure): void
    {
        if ([] !== $failure->getWrappedExceptions(CuratedListEntryNotFound::class)) {
            throw $this->createNotFoundException();
        }
    }

    private function backToList(): RedirectResponse
    {
        return $this->redirectToRoute('admin_curated_list', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function renderList(FormInterface $form, int $status = Response::HTTP_OK): Response
    {
        return $this->render('admin/cms/curated/index.html.twig', [
            'rows' => $this->entries->rows(),
            'form' => $form->createView(),
            'min_venues' => $this->minVenues,
            'csrf_id' => self::CSRF_ID,
        ], new Response(status: $status));
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function renderEdit(CuratedListEntryEdit $entry, FormInterface $form, int $status = Response::HTTP_OK, bool $stale = false): Response
    {
        return $this->render('admin/cms/curated/edit.html.twig', [
            'entry' => $entry,
            'form' => $form->createView(),
            'stale' => $stale,
        ], new Response(status: $status));
    }
}
