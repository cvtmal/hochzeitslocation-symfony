<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Admin\ReadModel\AuditLogQuery;
use App\Cms\Exception\ExpertReportNotFound;
use App\Cms\Exception\ExpertReportSlugTaken;
use App\Cms\Exception\ExpertReportStale;
use App\Cms\Exception\InvalidExpertReport;
use App\Cms\Form\ExpertReportData;
use App\Cms\Form\ExpertReportType;
use App\Cms\ReadModel\ExpertReportEditorQuery;
use App\Cms\ReadModel\ExpertReportEditorRow;
use App\Cms\ValueObject\CmsFlash;
use App\Cms\VenuePhotoUpload;
use App\Shared\Translation\LocalizedRoutes;
use App\Venues\Exception\VenueNotFound;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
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
 * Creates and edits an Erfahrungsbericht (#22), the guide editor's flow: PRG with a 303, no
 * command for unchanged input, 409 for a stale token with the input kept, 422 for invalid input
 * or a refusal of `SaveExpertReportHandler` on its field. An unknown id is a 404.
 */
#[IsGranted('ROLE_EDITOR')]
final class ExpertReportEditController extends AbstractController
{
    /** `InvalidExpertReport::$field` → the form's field and its message. */
    private const array FIELDS = [
        'slug' => ['slug', 'expert_reports.error.slug_format'],
        'title' => ['title', 'expert_reports.error.invalid'],
        'meta description' => ['metaDescription', 'expert_reports.error.invalid'],
        'h1' => ['h1', 'expert_reports.error.invalid'],
        'intro' => ['intro', 'expert_reports.error.invalid'],
        'body' => ['body', 'expert_reports.error.invalid'],
        'quote' => ['quote', 'expert_reports.error.invalid'],
        'video' => ['videoUrl', 'expert_reports.error.video_url'],
        'cover' => ['cover', 'expert_reports.error.cover'],
        'author' => ['authorId', 'expert_reports.error.author'],
        'published on' => ['publishedOn', 'expert_reports.error.published_on'],
    ];

    public function __construct(
        private readonly ExpertReportEditorQuery $reports,
        private readonly AuditLogQuery $auditLog,
        private readonly VenuePhotoUpload $upload,
        private readonly MessageBusInterface $commandBus,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/admin/profi-empfehlungen/neu', name: 'admin_expert_reports_new', methods: ['GET', 'POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function create(Request $request): Response
    {
        return $this->handle(null, $request);
    }

    #[Route('/admin/profi-empfehlungen/{id}', name: 'admin_expert_reports_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function edit(string $id, Request $request): Response
    {
        $report = $this->reports->byId($id) ?? throw $this->createNotFoundException();

        return $this->handle($report, $request);
    }

    private function handle(?ExpertReportEditorRow $report, Request $request): Response
    {
        $data = ExpertReportData::fromRow($report);
        $form = $this->createForm(ExpertReportType::class, $data);
        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            return $this->renderEditor($report, $form, $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
        }
        if (!$form->isValid() || !$this->acceptsCover($data->cover, $form)) {
            return $this->renderEditor($report, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (null !== $report && !$data->changes(ExpertReportData::fromRow($report), $report->hasCover())) {
            $this->addFlash('success', CmsFlash::message('expert_reports.flash.unchanged', ['name' => $report->h1]));

            return $this->redirectToRoute('admin_expert_reports_edit', ['id' => $report->id], Response::HTTP_SEE_OTHER);
        }

        try {
            $envelope = $this->commandBus->dispatch($data->toCommand($report?->id));
        } catch (HandlerFailedException $failure) {
            return $this->refused($failure, $report, $form);
        }
        $id = $envelope->last(HandledStamp::class)?->getResult();
        if (!\is_string($id)) {
            throw new \LogicException('SaveExpertReport answers the report\'s id.');
        }

        $this->addFlash('success', CmsFlash::message('expert_reports.flash.saved', ['name' => (string) $data->h1]));

        return $this->redirectToRoute('admin_expert_reports_edit', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /**
     * The two limits of an upload that `VenuePhotoUpload::rule()` cannot hold.
     *
     * @param FormInterface<mixed> $form
     */
    private function acceptsCover(?UploadedFile $cover, FormInterface $form): bool
    {
        if (null === $cover) {
            return true;
        }
        if ($this->upload->isTooTall($cover->getPathname())) {
            $error = $this->translator->trans('cms.photo.too_tall', ['ratio' => $this->upload->maxPortraitRatio()], 'validators');
        } elseif ($this->upload->hasTooManyScans($cover->getPathname(), (string) $cover->getMimeType())) {
            $error = $this->translator->trans('cms.photo.unreadable', [], 'validators');
        } else {
            return true;
        }
        $form->get('cover')->addError(new FormError($error));

        return false;
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function refused(HandlerFailedException $failure, ?ExpertReportEditorRow $report, FormInterface $form): Response
    {
        if ([] !== $failure->getWrappedExceptions(ExpertReportNotFound::class)) {
            throw $this->createNotFoundException();
        }
        if ([] !== $failure->getWrappedExceptions(ExpertReportStale::class)) {
            $form->addError(new FormError($this->translator->trans('expert_reports.error.stale', [], 'cms')));

            return $this->renderEditor($report, $form, Response::HTTP_CONFLICT, stale: true);
        }
        if ([] !== $failure->getWrappedExceptions(ExpertReportSlugTaken::class)) {
            $form->get('slug')->addError(new FormError($this->translator->trans('expert_reports.error.slug_taken', [], 'cms')));

            return $this->renderEditor($report, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ([] !== $failure->getWrappedExceptions(VenueNotFound::class)) {
            $form->get('venueNumber')->addError(new FormError($this->translator->trans('expert_reports.error.venue', [], 'cms')));

            return $this->renderEditor($report, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $invalid = $failure->getWrappedExceptions(InvalidExpertReport::class);
        if ([] === $invalid) {
            throw $failure;
        }
        $error = reset($invalid);
        [$field, $message] = self::FIELDS[$error->field] ?? [null, 'expert_reports.error.invalid'];
        $target = null === $field ? $form : $form->get($field);
        $target->addError(new FormError($this->translator->trans($message, [], 'cms')));

        return $this->renderEditor($report, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function renderEditor(?ExpertReportEditorRow $report, FormInterface $form, int $status = Response::HTTP_OK, bool $stale = false): Response
    {
        return $this->render('admin/cms/expert_reports/edit.html.twig', [
            'report' => $report,
            'form' => $form,
            'stale' => $stale,
            'last_edit' => null === $report ? null : ($this->auditLog->forSubject('expert_report', $report->slug, 1)[0] ?? null),
        ], new Response(status: $status));
    }
}
