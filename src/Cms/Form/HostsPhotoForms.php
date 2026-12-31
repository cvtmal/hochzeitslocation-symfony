<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Admin\Form\ConfirmActionType;
use App\Cms\VenuePhotoUpload;
use App\Media\Exception\UnreadableImage;
use App\Venues\Command\AddVenuePhoto;
use App\Venues\Command\RemoveVenueHostsPhoto;
use App\Venues\Command\ReplaceVenueHostsPhoto;
use App\Venues\Exception\VenueNotFound;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The two forms of the card "Gastgeber-Foto" (#96) and what they do, for /admin and /konto alike. Access and the
 * upload limiter are the caller's. The card is `admin/cms/venue/_hosts_photo.html.twig`; it stands outside every other
 * form of the page, because forms do not nest.
 */
final readonly class HostsPhotoForms
{
    /** The card's id, where both actions redirect to. */
    public const string ANCHOR = 'gastgeber';

    public function __construct(
        private FormFactoryInterface $forms,
        private VenuePhotoUpload $upload,
        private MessageBusInterface $commandBus,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return FormInterface<mixed>
     */
    public function upload(): FormInterface
    {
        return $this->forms->createNamed('hosts_photo', HostsPhotoType::class);
    }

    /**
     * @return FormInterface<mixed>
     */
    public function removal(): FormInterface
    {
        return $this->forms->createNamed('hosts_photo_remove', ConfirmActionType::class);
    }

    /**
     * Stores the photo of a handled upload form; false when it is refused, with the reason on the form.
     *
     * @param FormInterface<mixed> $form
     *
     * @throws NotFoundHttpException when the venue went away during the save
     */
    public function save(FormInterface $form, int $number): bool
    {
        if (!$form->isSubmitted() || !$form->isValid()) {
            return false;
        }

        $file = $form->get('file')->getData();
        \assert($file instanceof UploadedFile);
        $path = $file->getPathname();
        $mime = (string) $file->getMimeType();
        $extension = AddVenuePhoto::EXTENSIONS[$mime] ?? null;
        if (null === $extension) {
            return $this->refuse($form, 'cms.photo.type');
        }
        if ($this->upload->isTooTall($path)) {
            return $this->refuse($form, 'cms.photo.too_tall', ['ratio' => $this->upload->maxPortraitRatio()]);
        }
        if ($this->upload->hasTooManyScans($path, $mime)) {
            return $this->refuse($form, 'cms.photo.unreadable');
        }

        try {
            $this->commandBus->dispatch(new ReplaceVenueHostsPhoto($number, $path, $extension));
        } catch (HandlerFailedException $failure) {
            if ([] !== $failure->getWrappedExceptions(UnreadableImage::class)) {
                return $this->refuse($form, 'cms.photo.unreadable');
            }

            throw $this->notFound($failure) ?? $failure;
        }

        return true;
    }

    /**
     * Removes the photo when the handled form carries its token; without a photo nothing happens.
     *
     * @param FormInterface<mixed> $form
     *
     * @throws NotFoundHttpException when the venue went away meanwhile
     */
    public function remove(FormInterface $form, int $number): bool
    {
        if (!$form->isSubmitted() || !$form->isValid()) {
            return false;
        }

        try {
            $this->commandBus->dispatch(new RemoveVenueHostsPhoto($number));
        } catch (HandlerFailedException $failure) {
            throw $this->notFound($failure) ?? $failure;
        }

        return true;
    }

    /**
     * Puts a message of the `validators` catalogue at the file field; always false, for the caller to return.
     *
     * @param FormInterface<mixed> $form
     * @param array<string, mixed> $parameters
     */
    public function refuse(FormInterface $form, string $key, array $parameters = []): false
    {
        $form->get('file')->addError(new FormError($this->translator->trans($key, $parameters, 'validators')));

        return false;
    }

    private function notFound(HandlerFailedException $failure): ?NotFoundHttpException
    {
        return [] === $failure->getWrappedExceptions(VenueNotFound::class) ? null : new NotFoundHttpException('Not Found');
    }
}
