<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Admin\ReadModel\AuditLogQuery;
use App\Cms\Form\ChangedFields;
use App\Cms\Form\RegionData;
use App\Cms\Form\RegionEditorType;
use App\Cms\ReadModel\RegionAdminQuery;
use App\Cms\ReadModel\RegionEdit;
use App\Cms\ReadModel\RegionTownQuery;
use App\Cms\ValueObject\CmsFlash;
use App\Geo\Command\SaveRegion;
use App\Geo\Exception\InvalidRegion;
use App\Geo\Exception\InvalidRegionRule;
use App\Geo\Exception\RegionSlugReserved;
use App\Geo\Exception\RegionSlugTaken;
use App\Geo\ValueObject\RegionRule;
use App\Geo\ValueObject\RegionType;
use App\Shared\Translation\LocalizedRoutes;
use App\Shared\Twig\SwissFormatExtension;
use App\Venues\Command\RecomputeVenueRegions;
use App\Venues\ValueObject\RecomputeRegionsResult;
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
 * The region editor (#76): a new region (`new`) and a stored one (`edit`). PRG with a 303;
 * an unchanged stored region dispatches nothing. A save dispatches SaveRegion, then
 * RecomputeVenueRegions as the last dispatch (P8; it clears the entity manager), whose
 * counts go into the flash. A refused slug, field or rule is a 422 on its field or the form.
 */
#[IsGranted('ROLE_EDITOR')]
#[Route('/admin/regionen', options: [LocalizedRoutes::UNLOCALIZED => true])]
final class RegionEditController extends AbstractController
{
    public function __construct(
        private readonly RegionAdminQuery $regions,
        private readonly RegionTownQuery $towns,
        private readonly AuditLogQuery $auditLog,
        private readonly MessageBusInterface $commandBus,
        private readonly TranslatorInterface $translator,
        private readonly SwissFormatExtension $format,
    ) {
    }

    #[Route('/neu', name: 'admin_regions_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        return $this->editor($request, null);
    }

    #[Route('/{id}', name: 'admin_regions_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request): Response
    {
        $region = $this->regions->byId($id) ?? throw $this->createNotFoundException();

        return $this->editor($request, $region);
    }

    private function editor(Request $request, ?RegionEdit $region): Response
    {
        $data = null === $region ? RegionData::blank() : RegionData::fromEdit($region);
        $form = $this->createForm(RegionEditorType::class, $data, [
            'parents' => $this->regions->parentChoices($region?->id),
            'municipality_labels' => $this->towns->municipalityLabels($data->municipalities),
            'town_url' => $this->generateUrl('admin_api_cms_region_towns'),
        ]);
        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            return $this->renderEditor($region, $form, $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
        }
        if (!$form->isValid()) {
            return $this->renderEditor($region, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (null !== $region && [] === ChangedFields::between(RegionData::fromEdit($region), $data)) {
            $this->addFlash('success', CmsFlash::message('region.editor.flash.unchanged', ['name' => $region->name]));

            return $this->redirectToRoute('admin_regions_edit', ['id' => $region->id], Response::HTTP_SEE_OTHER);
        }

        $towns = $this->towns->byIds($data->pickedTownIds());
        $unresolved = $data->unresolvedTowns($towns);
        if ([] !== $unresolved) {
            foreach ($unresolved as $path) {
                $field = $form;
                foreach ($path as $child) {
                    $field = $field->get($child);
                }
                $field->addError(new FormError($this->translator->trans('region.editor.error.town_unknown', [], 'cms')));
            }

            return $this->renderEditor($region, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $rule = RegionRule::fromArray($data->rule($towns));
        } catch (InvalidRegionRule) {
            $form->addError(new FormError($this->translator->trans('region.editor.error.rule', [], 'cms')));

            return $this->renderEditor($region, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $command = new SaveRegion(
            $region?->id,
            (string) $data->slug,
            (string) $data->name,
            $data->type ?? RegionType::Area,
            $data->parentId,
            (string) $data->mainKeyword,
            $data->isLake,
            $data->stated,
            $rule,
        );

        try {
            $id = $this->commandBus->dispatch($command)->last(HandledStamp::class)?->getResult();
        } catch (HandlerFailedException $failure) {
            return $this->refused($failure, $region, $form);
        }
        \assert(\is_string($id));

        // Last: it clears the entity manager, so nothing may follow it but reads by SQL.
        $result = $this->commandBus->dispatch(new RecomputeVenueRegions())->last(HandledStamp::class)?->getResult();
        \assert($result instanceof RecomputeRegionsResult);

        $this->addFlash('success', CmsFlash::message(null === $region ? 'region.editor.flash.created' : 'region.editor.flash.saved', [
            'name' => (string) $data->name,
            'changed' => $this->format->number($result->changed),
            'changed_count' => $result->changed,
            'without' => $this->format->number($result->withoutRegion),
        ]));

        return $this->redirectToRoute('admin_regions_edit', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /**
     * The handler's refusals on the form: a refused slug on the slug field, an invalid field
     * on that field, an unknown region on the form; all 422. Anything else rethrows.
     *
     * @param FormInterface<mixed> $form
     */
    private function refused(HandlerFailedException $failure, ?RegionEdit $region, FormInterface $form): Response
    {
        [$field, $key] = match (true) {
            [] !== $failure->getWrappedExceptions(RegionSlugReserved::class) => ['slug', 'region.editor.error.slug_reserved'],
            [] !== $failure->getWrappedExceptions(RegionSlugTaken::class) => ['slug', 'region.editor.error.slug_taken'],
            default => [null, null],
        };
        if (null === $key) {
            $invalid = $failure->getWrappedExceptions(InvalidRegion::class);
            if ([] === $invalid) {
                throw $failure;
            }
            $problem = reset($invalid)->problem();
            $key = 'region.editor.error.'.$problem;
            $field = match ($problem) {
                InvalidRegion::SLUG_FORMAT => 'slug',
                InvalidRegion::NAME => 'name',
                InvalidRegion::MAIN_KEYWORD => 'mainKeyword',
                InvalidRegion::HUB_WITH_PARENT, InvalidRegion::UNKNOWN_PARENT, InvalidRegion::PARENT_LOOP => 'parentId',
                default => null,
            };
        }

        $error = new FormError($this->translator->trans($key, [], 'cms'));
        null === $field ? $form->addError($error) : $form->get($field)->addError($error);

        return $this->renderEditor($region, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function renderEditor(?RegionEdit $region, FormInterface $form, int $status): Response
    {
        return $this->render('admin/cms/region/edit.html.twig', [
            'region' => $region,
            'form' => $form,
            'venues' => null === $region ? [] : $this->regions->venues($region->id),
            'last_edit' => null === $region ? null : ($this->auditLog->forSubject('region', $region->slug, 1)[0] ?? null),
        ], new Response(status: $status));
    }
}
