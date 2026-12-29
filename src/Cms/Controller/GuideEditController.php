<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Admin\ReadModel\AuditLogQuery;
use App\Cms\Exception\GuideNotFound;
use App\Cms\Exception\GuideSlugTaken;
use App\Cms\Exception\GuideStale;
use App\Cms\Exception\InvalidGuide;
use App\Cms\Form\GuideData;
use App\Cms\Form\GuideType;
use App\Cms\ReadModel\GuideEditorQuery;
use App\Cms\ReadModel\GuideEditorRow;
use App\Cms\ValueObject\CmsFlash;
use App\Shared\Translation\LocalizedRoutes;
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
 * Creates and edits a guide (#80), the text-block editor's flow (#26) as the author editor: PRG
 * with a 303, no command for unchanged input, 409 for a stale token with the input kept, 422
 * for invalid input or a refusal of `SaveGuideHandler` on its field. An unknown id is a 404.
 */
#[IsGranted('ROLE_EDITOR')]
final class GuideEditController extends AbstractController
{
    /** `InvalidGuide::$field` → the form's field and its message. */
    private const array FIELDS = [
        'slug' => ['slug', 'guides.error.slug_format'],
        'title' => ['title', 'guides.error.invalid'],
        'meta description' => ['metaDescription', 'guides.error.invalid'],
        'h1' => ['h1', 'guides.error.invalid'],
        'intro' => ['intro', 'guides.error.invalid'],
        'body' => ['body', 'guides.error.invalid'],
        'list heading' => ['listHeading', 'guides.error.invalid'],
        'criteria' => ['criteria', 'guides.error.criteria'],
        'faq' => ['faqRows', 'guides.error.faq'],
        'author' => ['authorId', 'guides.error.author'],
        'published on' => ['publishedOn', 'guides.error.published_on'],
        'video' => ['videoUrl', 'guides.error.video_url'],
    ];

    public function __construct(
        private readonly GuideEditorQuery $guides,
        private readonly AuditLogQuery $auditLog,
        private readonly MessageBusInterface $commandBus,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/admin/ratgeber/neu', name: 'admin_guides_new', methods: ['GET', 'POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function create(Request $request): Response
    {
        return $this->handle(null, $request);
    }

    #[Route('/admin/ratgeber/{id}', name: 'admin_guides_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function edit(string $id, Request $request): Response
    {
        $guide = $this->guides->byId($id) ?? throw $this->createNotFoundException();

        return $this->handle($guide, $request);
    }

    private function handle(?GuideEditorRow $guide, Request $request): Response
    {
        $data = GuideData::fromRow($guide);
        $form = $this->createForm(GuideType::class, $data, ['guide' => $guide]);
        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            return $this->renderEditor($guide, $form, $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
        }
        if (!$form->isValid()) {
            return $this->renderEditor($guide, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (null !== $guide && !$data->changes(GuideData::fromRow($guide))) {
            $this->addFlash('success', CmsFlash::message('guides.flash.unchanged', ['name' => $guide->h1]));

            return $this->redirectToRoute('admin_guides_edit', ['id' => $guide->id], Response::HTTP_SEE_OTHER);
        }

        try {
            $envelope = $this->commandBus->dispatch($data->toCommand($guide?->id));
        } catch (HandlerFailedException $failure) {
            return $this->refused($failure, $guide, $form);
        }
        $id = $envelope->last(HandledStamp::class)?->getResult();
        if (!\is_string($id)) {
            throw new \LogicException('SaveGuide answers the guide\'s id.');
        }

        $this->addFlash('success', CmsFlash::message('guides.flash.saved', ['name' => (string) $data->h1]));

        return $this->redirectToRoute('admin_guides_edit', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function refused(HandlerFailedException $failure, ?GuideEditorRow $guide, FormInterface $form): Response
    {
        if ([] !== $failure->getWrappedExceptions(GuideNotFound::class)) {
            throw $this->createNotFoundException();
        }
        if ([] !== $failure->getWrappedExceptions(GuideStale::class)) {
            $form->addError(new FormError($this->translator->trans('guides.error.stale', [], 'cms')));

            return $this->renderEditor($guide, $form, Response::HTTP_CONFLICT, stale: true);
        }
        if ([] !== $failure->getWrappedExceptions(GuideSlugTaken::class)) {
            $form->get('slug')->addError(new FormError($this->translator->trans('guides.error.slug_taken', [], 'cms')));

            return $this->renderEditor($guide, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $invalid = $failure->getWrappedExceptions(InvalidGuide::class);
        if ([] === $invalid) {
            throw $failure;
        }
        $error = reset($invalid);
        [$field, $message] = self::FIELDS[$error->field] ?? [null, 'guides.error.invalid'];
        $target = null === $field ? $form : $form->get($field);
        $target->addError(new FormError($this->translator->trans($message, [], 'cms')));

        return $this->renderEditor($guide, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function renderEditor(?GuideEditorRow $guide, FormInterface $form, int $status = Response::HTTP_OK, bool $stale = false): Response
    {
        return $this->render('admin/cms/guides/edit.html.twig', [
            'guide' => $guide,
            'form' => $form,
            'stale' => $stale,
            'last_edit' => null === $guide ? null : ($this->auditLog->forSubject('guide', $guide->slug, 1)[0] ?? null),
        ], new Response(status: $status));
    }
}
