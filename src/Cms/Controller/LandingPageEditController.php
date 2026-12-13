<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Admin\ReadModel\AuditLogQuery;
use App\Cms\Command\SaveLandingPage;
use App\Cms\Exception\InvalidLandingPage;
use App\Cms\Exception\LandingPageSlugReserved;
use App\Cms\Exception\LandingPageSlugTaken;
use App\Cms\Exception\LandingPageStale;
use App\Cms\Form\ChangedFields;
use App\Cms\Form\LandingPageData;
use App\Cms\Form\LandingPageEditorType;
use App\Cms\ReadModel\LandingPageEdit;
use App\Cms\ReadModel\LandingPageEditQuery;
use App\Cms\ValueObject\CmsFlash;
use App\Shared\Extension\LandingPagePreview;
use App\Shared\Translation\LocalizedRoutes;
use App\Shared\ValueObject\LandingPageFacts;
use App\Shared\ValueObject\LandingPageType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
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
 * The landing editor (#76): a stored page (`edit`) and the page of a region that has none
 * (`new`, `?region=<slug>`). PRG with a 303; an unchanged stored page dispatches nothing; a
 * stale token is a 409 with the input kept and a reload link; a refused slug or an invalid
 * page a 422. Type, region, criteria and parent go back to SaveLandingPage as loaded (P4).
 */
#[IsGranted('ROLE_EDITOR')]
#[Route('/admin/landingpages', options: [LocalizedRoutes::UNLOCALIZED => true])]
final class LandingPageEditController extends AbstractController
{
    public function __construct(
        private readonly LandingPageEditQuery $pages,
        private readonly LandingPagePreview $preview,
        private readonly AuditLogQuery $auditLog,
        private readonly MessageBusInterface $commandBus,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/neu', name: 'admin_landing_pages_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $regionSlug = $request->query->all()['region'] ?? null;
        if (!\is_string($regionSlug) || '' === $regionSlug) {
            throw $this->createNotFoundException();
        }
        $region = $this->pages->newRegionPage($regionSlug) ?? throw $this->createNotFoundException();
        $existing = $this->pages->pageOfRegion($region->regionSlug);
        if (null !== $existing) {
            return $this->redirectToRoute('admin_landing_pages_edit', ['id' => $existing], Response::HTTP_SEE_OTHER);
        }

        $page = new LandingPageEdit(
            '', $region->regionSlug, $region->name, LandingPageType::Region, $region->regionSlug, [], $region->parentSlug,
            null, true, null, null, null, null, [], [], '0',
        );

        return $this->editor($request, $page, isNew: true);
    }

    #[Route('/{id}', name: 'admin_landing_pages_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request): Response
    {
        $page = $this->pages->byId($id) ?? throw $this->createNotFoundException();

        return $this->editor($request, $page, isNew: false);
    }

    /**
     * @param LandingPageEdit $page the page as loaded; for a new page the preset, with id ''
     */
    private function editor(Request $request, LandingPageEdit $page, bool $isNew): Response
    {
        $facts = $this->preview->facts($page->slug, $page->name, $page->type, $page->regionSlug, self::criteria($page->criteria));
        $data = LandingPageData::fromEdit($page);
        $form = $this->createForm(LandingPageEditorType::class, $data, ['facts' => $facts]);
        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            return $this->renderEditor($page, $isNew, $facts, $form, $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
        }
        if (!$form->isValid()) {
            return $this->renderEditor($page, $isNew, $facts, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (!$isNew && [] === ChangedFields::between(LandingPageData::fromEdit($page), $data)) {
            $this->addFlash('success', CmsFlash::message('landing.editor.flash.unchanged', ['name' => $page->name]));

            return $this->redirectToRoute('admin_landing_pages_edit', ['id' => $page->id], Response::HTTP_SEE_OTHER);
        }

        $slug = (string) $data->slug;
        $command = new SaveLandingPage(
            $isNew ? null : $page->id,
            $slug,
            (string) $data->name,
            $page->type,
            $page->regionSlug,
            $page->criteria,
            $page->parentSlug,
            $data->mainKeyword,
            $data->indexable,
            $data->title,
            $data->metaDescription,
            $data->h1,
            $data->intro,
            $data->sections(),
            $data->faq(),
            $isNew ? null : $data->loadedAt(),
        );

        try {
            $id = $this->commandBus->dispatch($command)->last(HandledStamp::class)?->getResult();
        } catch (HandlerFailedException $failure) {
            return $this->refused($failure, $page, $isNew, $facts, $form);
        }
        \assert(\is_string($id));

        $this->addFlash('success', CmsFlash::message($isNew ? 'landing.editor.flash.created' : 'landing.editor.flash.saved', ['name' => (string) $data->name]));
        if (!$isNew && $slug !== $page->slug) {
            $this->addFlash('success', CmsFlash::message('landing.editor.flash.moved', ['old' => '/'.$page->slug, 'new' => '/'.$slug]));
        }

        return $this->redirectToRoute('admin_landing_pages_edit', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /**
     * The handler's refusals on the form: a stale page 409, a refused slug 422 on the slug
     * field, any other invalid page 422 on the form. Anything else rethrows.
     *
     * @param FormInterface<mixed> $form
     */
    private function refused(HandlerFailedException $failure, LandingPageEdit $page, bool $isNew, LandingPageFacts $facts, FormInterface $form): Response
    {
        if ([] !== $failure->getWrappedExceptions(LandingPageStale::class)) {
            $form->addError(new FormError($this->translator->trans('text.error.stale', [], 'cms')));

            return $this->renderEditor($page, $isNew, $facts, $form, Response::HTTP_CONFLICT, stale: true);
        }

        $slugError = match (true) {
            [] !== $failure->getWrappedExceptions(LandingPageSlugReserved::class) => 'landing.editor.error.slug_reserved',
            [] !== $failure->getWrappedExceptions(LandingPageSlugTaken::class) => 'landing.editor.error.slug_taken',
            default => null,
        };
        $invalid = $failure->getWrappedExceptions(InvalidLandingPage::class);
        if (null === $slugError && [] === $invalid) {
            throw $failure;
        }
        if (null === $slugError) {
            $error = reset($invalid);
            $slugError = match ($error->slugProblem()) {
                InvalidLandingPage::SLUG_COMBO => 'landing.editor.error.slug_combo',
                InvalidLandingPage::SLUG_FORMAT => 'landing.editor.error.slug_format',
                default => null,
            };
        }

        if (null === $slugError) {
            $form->addError(new FormError($this->translator->trans('landing.editor.error.invalid', [], 'cms')));
        } else {
            $form->get('slug')->addError(new FormError($this->translator->trans($slugError, [], 'cms')));
        }

        return $this->renderEditor($page, $isNew, $facts, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function renderEditor(LandingPageEdit $page, bool $isNew, LandingPageFacts $facts, FormInterface $form, int $status, bool $stale = false): Response
    {
        return $this->render('admin/cms/landing/edit.html.twig', [
            'page' => $page,
            'is_new' => $isNew,
            'facts' => $facts,
            'criteria' => self::criteriaLines($page->criteria),
            'form' => $form,
            'stale' => $stale,
            'last_edit' => $isNew ? null : ($this->auditLog->forSubject('landing_page', $page->slug, 1)[0] ?? null),
        ], new Response(status: $status));
    }

    /**
     * The stored criteria in the shape LandingPagePreview takes; an item of another shape is
     * left out (the handler stores none).
     *
     * @param array<mixed> $criteria
     *
     * @return array<string, string|list<string>>
     */
    private static function criteria(array $criteria): array
    {
        $checked = [];
        foreach ($criteria as $parameter => $value) {
            if (!\is_string($parameter)) {
                continue;
            }
            if (\is_string($value)) {
                $checked[$parameter] = $value;
            } elseif (\is_array($value)) {
                $checked[$parameter] = array_values(array_filter($value, \is_string(...)));
            }
        }

        return $checked;
    }

    /**
     * The criteria as read-only text, one `parameter: value, value` line each.
     *
     * @param array<mixed> $criteria
     *
     * @return list<string>
     */
    private static function criteriaLines(array $criteria): array
    {
        $lines = [];
        foreach (self::criteria($criteria) as $parameter => $value) {
            $lines[] = $parameter.': '.(\is_array($value) ? implode(', ', $value) : $value);
        }

        return $lines;
    }
}
