<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Cms\Command\UploadArticleImage;
use App\Cms\Exception\InvalidArticleImage;
use App\Cms\Form\ArticleImageType;
use App\Cms\ReadModel\ArticleImageList;
use App\Cms\ValueObject\CmsFlash;
use App\Cms\VenuePhotoUpload;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The images for the text of articles (#24.6): an upload form and every image with the Markdown
 * line that puts it into a guide. A saved upload redirects, a refused file is a 422 on its field.
 */
#[IsGranted('ROLE_EDITOR')]
final class ArticleImageController extends AbstractController
{
    public function __construct(
        private readonly ArticleImageList $images,
        private readonly VenuePhotoUpload $upload,
        private readonly MessageBusInterface $commandBus,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/admin/ratgeber/bilder', name: 'admin_guides_images', methods: ['GET', 'POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(Request $request): Response
    {
        $form = $this->createForm(ArticleImageType::class);
        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            return $this->renderImages($form, $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
        }
        if (!$form->isValid()) {
            return $this->renderImages($form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $file = $form->get('file')->getData();
        \assert($file instanceof UploadedFile);
        $path = $file->getPathname();
        $mime = (string) $file->getMimeType();
        if ($this->upload->isTooTall($path)) {
            return $this->refuse($form, 'cms.photo.too_tall', ['ratio' => $this->upload->maxPortraitRatio()]);
        }
        if ($this->upload->hasTooManyScans($path, $mime)) {
            return $this->refuse($form, 'cms.photo.unreadable');
        }

        try {
            $this->commandBus->dispatch(UploadArticleImage::fromFile($path, $mime));
        } catch (HandlerFailedException $failure) {
            if ([] === $failure->getWrappedExceptions(InvalidArticleImage::class)) {
                throw $failure;
            }

            return $this->refuse($form, 'cms.photo.unreadable');
        }

        $this->addFlash('success', CmsFlash::message('article_images.flash.uploaded'));

        return $this->redirectToRoute('admin_guides_images', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * @param FormInterface<mixed> $form
     * @param array<string, float> $parameters
     */
    private function refuse(FormInterface $form, string $message, array $parameters = []): Response
    {
        $form->get('file')->addError(new FormError($this->translator->trans($message, $parameters, 'validators')));

        return $this->renderImages($form, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function renderImages(FormInterface $form, int $status): Response
    {
        return $this->render('admin/cms/guides/images.html.twig', [
            'form' => $form,
            'images' => $this->images->all(),
        ], new Response(status: $status));
    }
}
