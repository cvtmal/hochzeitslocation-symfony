<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\CommandHandler\SaveAuthorHandler;
use App\Cms\VenuePhotoUpload;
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
 * One image for the text of articles (#24.6), with a venue photo's limits (VenuePhotoUpload::rule());
 * the portrait and the scan limit are the controller's, as the rule cannot hold them. The client's
 * file name is made safe before validation (SafeClientName); `file-limit.js` refuses a file above
 * the limit in the browser.
 */
final class ArticleImageType extends AbstractType
{
    public function __construct(
        private readonly VenuePhotoUpload $upload,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('file', FileType::class, [
            'label' => 'article_images.field.file',
            'help' => 'article_images.help.file',
            'constraints' => [new Assert\NotNull(message: 'cms.photo.missing'), $this->upload->rule()],
            'attr' => [
                'accept' => implode(',', array_keys(SaveAuthorHandler::EXTENSIONS)),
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

    public function getBlockPrefix(): string
    {
        return 'article_image';
    }
}
