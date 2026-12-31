<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\VenuePhotoUpload;
use App\Venues\Command\AddVenuePhoto;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The upload of the hosts' photo (#96). No data class: `rule()` is built at runtime, so it cannot be an attribute.
 * The limits `rule()` cannot hold are in `HostsPhotoForms::save()`.
 */
final class HostsPhotoType extends AbstractType
{
    public function __construct(
        private readonly VenuePhotoUpload $upload,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('file', FileType::class, [
            'label' => 'hosts_photo.field.file',
            'help' => 'hosts_photo.help.file',
            'required' => false,
            'constraints' => [new Assert\NotNull(message: 'cms.photo.missing'), $this->upload->rule()],
            'attr' => [
                'accept' => implode(',', array_keys(AddVenuePhoto::EXTENSIONS)),
                'data-max-bytes' => VenuePhotoUpload::MAX_BYTES,
                'data-max-message' => $this->translator->trans('cms.photo.too_large', [], 'validators'),
            ],
        ]);

        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $data = $event->getData();
            if (\is_array($data) && ($data['file'] ?? null) instanceof UploadedFile) {
                $data['file'] = SafeClientName::of($data['file']);
                $event->setData($data);
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'cms']);
    }
}
