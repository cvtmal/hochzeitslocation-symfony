<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\VenuePhotoUpload;
use App\Media\Exception\UnreadableImage;
use App\Venues\Command\AddVenuePhoto;
use App\Venues\Exception\VenueRuleViolation;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Adds the photo of the form for a browser without JavaScript (#45, #101); the island talks to `portal_api_photos_*`.
 * The limiter comes first, so every attempt counts, as in the API controller.
 */
final readonly class PhotoUploadSaver
{
    public function __construct(
        private VenuePhotoUpload $upload,
        private TranslatorInterface $translator,
        private MessageBusInterface $commandBus,
        private RateLimiterFactoryInterface $portalUploadLimiter,
    ) {
    }

    /**
     * @param FormInterface<mixed> $form a submitted `PhotoUploadType`
     *
     * @return bool false when the photo was refused; the form then holds the reason
     */
    public function save(FormInterface $form, int $number, string $managerId): bool
    {
        if (!$this->portalUploadLimiter->create($managerId)->consume(1)->isAccepted()) {
            return $this->refuse($form, $this->translator->trans('portal.photo.rate_limited', [], 'validators'));
        }
        if (!$form->isValid()) {
            return false;
        }

        $file = $form->get('file')->getData();
        \assert($file instanceof UploadedFile);
        $extension = AddVenuePhoto::EXTENSIONS[(string) $file->getMimeType()] ?? null;
        if (null === $extension) {
            return $this->refuse($form, $this->translator->trans('cms.photo.type', [], 'validators'));
        }
        if ($this->upload->isTooTall($file->getPathname())) {
            return $this->refuse($form, $this->translator->trans('cms.photo.too_tall', ['ratio' => $this->upload->maxPortraitRatio()], 'validators'));
        }
        if ($this->upload->hasTooManyScans($file->getPathname(), (string) $file->getMimeType())) {
            return $this->refuse($form, $this->translator->trans('cms.photo.unreadable', [], 'validators'));
        }

        try {
            $this->commandBus->dispatch(new AddVenuePhoto($number, null, $file->getPathname(), $extension));
        } catch (HandlerFailedException $failure) {
            return $this->refuse($form, $this->failure($failure));
        }

        return true;
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function refuse(FormInterface $form, string $message): bool
    {
        $form->get('file')->addError(new FormError($message));

        return false;
    }

    private function failure(HandlerFailedException $failure): string
    {
        if ([] !== $failure->getWrappedExceptions(UnreadableImage::class)) {
            return $this->translator->trans('cms.photo.unreadable', [], 'validators');
        }

        $violation = VenueRuleViolation::unwrap($failure);

        return $this->translator->trans($violation->translationKey(), $violation->parameters, 'cms');
    }
}
