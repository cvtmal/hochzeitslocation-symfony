<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Admin\ReadModel\AuditLogQuery;
use App\Cms\Exception\AuthorNotFound;
use App\Cms\Exception\AuthorSlugTaken;
use App\Cms\Exception\AuthorStale;
use App\Cms\Exception\InvalidAuthor;
use App\Cms\Form\AuthorData;
use App\Cms\Form\AuthorType;
use App\Cms\ReadModel\AuthorEditorQuery;
use App\Cms\ReadModel\AuthorEditorRow;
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
 * Creates and edits an author of guides (#80), the text-block editor's flow (#26): PRG with a
 * 303, no command for unchanged input, 409 for a stale token with the input kept, 422 for
 * invalid input or a refusal of `SaveAuthorHandler` on its field. An unknown id is a 404.
 */
#[IsGranted('ROLE_EDITOR')]
final class AuthorEditController extends AbstractController
{
    /** `InvalidAuthor::$field` → the form's field and its message. */
    private const array FIELDS = [
        'slug' => ['slug', 'authors.error.slug_format'],
        'name' => ['name', 'authors.error.invalid'],
        'role' => ['role', 'authors.error.invalid'],
        'bio' => ['bio', 'authors.error.invalid'],
        'link' => ['linkUrl', 'authors.error.link'],
        'instagram' => ['instagram', 'authors.error.invalid'],
        'photo' => ['photo', 'authors.error.photo'],
    ];

    public function __construct(
        private readonly AuthorEditorQuery $authors,
        private readonly AuditLogQuery $auditLog,
        private readonly MessageBusInterface $commandBus,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/admin/ratgeber/autoren/neu', name: 'admin_authors_new', methods: ['GET', 'POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function create(Request $request): Response
    {
        return $this->handle(null, $request);
    }

    #[Route('/admin/ratgeber/autoren/{id}', name: 'admin_authors_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function edit(string $id, Request $request): Response
    {
        $author = $this->authors->byId($id) ?? throw $this->createNotFoundException();

        return $this->handle($author, $request);
    }

    private function handle(?AuthorEditorRow $author, Request $request): Response
    {
        $data = AuthorData::fromRow($author);
        $form = $this->createForm(AuthorType::class, $data);
        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            return $this->renderEditor($author, $form, $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
        }
        if (!$form->isValid()) {
            return $this->renderEditor($author, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (null !== $author && !$data->changes(AuthorData::fromRow($author), $author->hasPhoto())) {
            $this->addFlash('success', CmsFlash::message('authors.flash.unchanged', ['name' => $author->name]));

            return $this->redirectToRoute('admin_authors_edit', ['id' => $author->id], Response::HTTP_SEE_OTHER);
        }

        try {
            $envelope = $this->commandBus->dispatch($data->toCommand($author?->id));
        } catch (HandlerFailedException $failure) {
            return $this->refused($failure, $author, $form);
        }
        $id = $envelope->last(HandledStamp::class)?->getResult();
        if (!\is_string($id)) {
            throw new \LogicException('SaveAuthor answers the author\'s id.');
        }

        $this->addFlash('success', CmsFlash::message('authors.flash.saved', ['name' => (string) $data->name]));

        return $this->redirectToRoute('admin_authors_edit', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function refused(HandlerFailedException $failure, ?AuthorEditorRow $author, FormInterface $form): Response
    {
        if ([] !== $failure->getWrappedExceptions(AuthorNotFound::class)) {
            throw $this->createNotFoundException();
        }
        if ([] !== $failure->getWrappedExceptions(AuthorStale::class)) {
            $form->addError(new FormError($this->translator->trans('authors.error.stale', [], 'cms')));

            return $this->renderEditor($author, $form, Response::HTTP_CONFLICT, stale: true);
        }
        if ([] !== $failure->getWrappedExceptions(AuthorSlugTaken::class)) {
            $form->get('slug')->addError(new FormError($this->translator->trans('authors.error.slug_taken', [], 'cms')));

            return $this->renderEditor($author, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $invalid = $failure->getWrappedExceptions(InvalidAuthor::class);
        if ([] === $invalid) {
            throw $failure;
        }
        $error = reset($invalid);
        [$field, $message] = self::FIELDS[$error->field] ?? [null, 'authors.error.invalid'];
        $target = null === $field ? $form : $form->get($field);
        $target->addError(new FormError($this->translator->trans($message, [], 'cms')));

        return $this->renderEditor($author, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function renderEditor(?AuthorEditorRow $author, FormInterface $form, int $status = Response::HTTP_OK, bool $stale = false): Response
    {
        return $this->render('admin/cms/authors/edit.html.twig', [
            'author' => $author,
            'form' => $form,
            'stale' => $stale,
            'last_edit' => null === $author ? null : ($this->auditLog->forSubject('author', $author->slug, 1)[0] ?? null),
        ], new Response(status: $status));
    }
}
