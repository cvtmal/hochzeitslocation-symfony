<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Admin\Form\MarkdownType;
use App\Cms\CommandHandler\SaveAuthorHandler;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The author editor (#80). The photo follows the partner logo (#84): JPEG, PNG or WebP, up to
 * 5 MB and `MEDIA_MAX_PIXELS`, at least 360 px wide, because the generator never upscales. Its
 * client name is made safe before validation (#25, SafeClientName). `linkUrl` adds no scheme
 * (`default_protocol: null`): the handler refuses anything but http and https.
 */
final class AuthorType extends AbstractType
{
    public const string MAX_SIZE = '5M';
    public const int MIN_WIDTH = 360;

    public function __construct(
        #[Autowire('%app.media_max_pixels%')]
        private readonly int $maxPixels,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'authors.field.name',
                'attr' => ['data-counter-max' => AuthorData::NAME_MAX],
            ])
            ->add('slug', TextType::class, [
                'label' => 'authors.field.slug',
                'help' => 'authors.help.slug',
                'attr' => ['data-counter-max' => AuthorData::SLUG_MAX, 'spellcheck' => 'false', 'autocomplete' => 'off'],
            ])
            ->add('role', TextType::class, [
                'label' => 'authors.field.role',
                'help' => 'authors.help.role',
                'required' => false,
                'attr' => ['data-counter-max' => AuthorData::ROLE_MAX],
            ])
            ->add('bio', MarkdownType::class, [
                'label' => 'authors.field.bio',
                'help' => 'authors.help.bio',
                'required' => false,
                'attr' => ['rows' => 8, 'data-counter-max' => AuthorData::BIO_MAX],
            ])
            ->add('linkUrl', UrlType::class, [
                'label' => 'authors.field.link_url',
                'help' => 'authors.help.link_url',
                'required' => false,
                'default_protocol' => null,
                'attr' => ['data-counter-max' => AuthorData::LINK_MAX],
            ])
            ->add('instagram', TextType::class, [
                'label' => 'authors.field.instagram',
                'help' => 'authors.help.instagram',
                'required' => false,
                'invalid_message' => 'cms.venue.instagram.invalid',
                'invalid_message_parameters' => ['{{ value }}' => ''],
            ])
            ->add('photo', FileType::class, [
                'label' => 'authors.field.photo',
                'help' => 'authors.help.photo',
                'required' => false,
                'constraints' => [$this->photoRule()],
                'attr' => ['accept' => implode(',', array_keys(SaveAuthorHandler::EXTENSIONS))],
            ])
            ->add('removePhoto', CheckboxType::class, [
                'label' => 'authors.field.remove_photo',
                'required' => false,
            ])
            ->add('loadedAt', HiddenType::class);

        $builder->get('instagram')->addModelTransformer(new InstagramProfileTransformer());
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $data = $event->getData();
            if (\is_array($data) && ($data['photo'] ?? null) instanceof UploadedFile) {
                $data['photo'] = SafeClientName::of($data['photo']);
                $event->setData($data);
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => AuthorData::class, 'translation_domain' => 'cms']);
    }

    public function getBlockPrefix(): string
    {
        return 'author';
    }

    /**
     * Every message is a `validators` key without the file's name or size.
     */
    private function photoRule(): Assert\Image
    {
        return new Assert\Image(
            maxSize: self::MAX_SIZE,
            mimeTypes: array_keys(SaveAuthorHandler::EXTENSIONS),
            minWidth: self::MIN_WIDTH,
            maxPixels: $this->maxPixels,
            notFoundMessage: 'cms.author.photo.failed',
            notReadableMessage: 'cms.author.photo.failed',
            maxSizeMessage: 'cms.author.photo.too_large',
            mimeTypesMessage: 'cms.author.photo.type',
            disallowEmptyMessage: 'cms.author.photo.empty',
            uploadIniSizeErrorMessage: 'cms.author.photo.too_large',
            uploadFormSizeErrorMessage: 'cms.author.photo.too_large',
            uploadPartialErrorMessage: 'cms.author.photo.failed',
            uploadNoTmpDirErrorMessage: 'cms.author.photo.failed',
            uploadCantWriteErrorMessage: 'cms.author.photo.failed',
            uploadExtensionErrorMessage: 'cms.author.photo.failed',
            uploadErrorMessage: 'cms.author.photo.failed',
            sizeNotDetectedMessage: 'cms.author.photo.unreadable',
            minWidthMessage: 'cms.author.photo.too_narrow',
            maxPixelsMessage: 'cms.author.photo.too_many_pixels',
        );
    }
}
