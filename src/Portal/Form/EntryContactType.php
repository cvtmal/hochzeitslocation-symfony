<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\Form\PhoneNumberTransformer;
use App\Cms\Form\SafeClientName;
use App\Cms\VenuePhotoUpload;
use App\Venues\Command\AddVenuePhoto;
use App\Venues\ValueObject\ContactSalutation;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The hosts' photo and the contact fields in one form, so «Weiter» loses neither. The controller stores the photo with
 * `HostsPhotoForms`, which checks what the constraint here cannot.
 */
final class EntryContactType extends AbstractType
{
    public function __construct(
        private readonly VenuePhotoUpload $upload,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('file', FileType::class, [
                'label' => 'entry.field.hosts_photo',
                'help' => 'entry.screen.contact.photo.help',
                'mapped' => false,
                'required' => false,
                'constraints' => [$this->upload->rule()],
                'attr' => [
                    'accept' => implode(',', array_keys(AddVenuePhoto::EXTENSIONS)),
                    'data-max-bytes' => VenuePhotoUpload::MAX_BYTES,
                    'data-max-message' => $this->translator->trans('cms.photo.too_large', [], 'validators'),
                ],
            ])
            ->add('salutation', EnumType::class, [
                'class' => ContactSalutation::class,
                'label' => 'entry.field.salutation',
                'required' => false,
                'placeholder' => 'entry.placeholder.salutation',
            ])
            ->add('contactPerson', TextType::class, ['label' => 'entry.field.contact_person', 'required' => false])
            ->add('inquiryEmail', EmailType::class, ['label' => 'entry.field.inquiry_email', 'required' => false])
            ->add('phone', TelType::class, [
                'label' => 'entry.field.phone',
                'required' => false,
                'invalid_message' => 'cms.venue.phone.invalid',
                'invalid_message_parameters' => ['{{ value }}' => ''],
            ])
            ->add('website', UrlType::class, ['label' => 'entry.field.website', 'required' => false, 'default_protocol' => 'https']);

        $builder->get('phone')->addModelTransformer(new PhoneNumberTransformer());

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
        $resolver->setDefaults(['data_class' => EntryContactData::class, 'translation_domain' => 'portal']);
    }
}
