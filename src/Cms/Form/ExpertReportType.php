<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Admin\Form\MarkdownType;
use App\Cms\CommandHandler\SaveAuthorHandler;
use App\Cms\ReadModel\AuthorChoices;
use App\Cms\VenuePhotoUpload;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The Erfahrungsbericht editor (#22): the guide editor's fields without venue list and FAQ, plus
 * the venue by its number, a quote and a cover. The cover has the article images' limits
 * (VenuePhotoUpload); the controller checks the two that `rule()` cannot hold.
 */
final class ExpertReportType extends AbstractType
{
    public function __construct(
        private readonly AuthorChoices $authors,
        private readonly VenuePhotoUpload $upload,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('h1', TextType::class, [
                'label' => 'expert_reports.field.h1',
                'attr' => ['data-counter-max' => ExpertReportData::H1_MAX],
            ])
            ->add('slug', TextType::class, [
                'label' => 'expert_reports.field.slug',
                'help' => 'expert_reports.help.slug',
                'attr' => ['data-counter-max' => ExpertReportData::SLUG_MAX, 'spellcheck' => 'false', 'autocomplete' => 'off'],
            ])
            ->add('title', TextType::class, [
                'label' => 'expert_reports.field.title',
                'help' => 'expert_reports.help.title',
                'required' => false,
                'attr' => ['data-counter-max' => ExpertReportData::TITLE_MAX],
            ])
            ->add('metaDescription', TextType::class, [
                'label' => 'expert_reports.field.meta_description',
                'help' => 'expert_reports.help.meta_description',
                'required' => false,
                'attr' => ['data-counter-max' => ExpertReportData::META_MAX],
            ])
            ->add('videoUrl', TextType::class, [
                'label' => 'expert_reports.field.video_url',
                'help' => 'expert_reports.help.video_url',
                'required' => false,
                'attr' => ['inputmode' => 'url', 'spellcheck' => 'false', 'autocomplete' => 'off'],
            ])
            ->add('intro', MarkdownType::class, [
                'label' => 'expert_reports.field.intro',
                'help' => 'expert_reports.help.markdown',
                'required' => false,
                'attr' => ['rows' => 5, 'data-counter-max' => ExpertReportData::INTRO_MAX],
            ])
            ->add('body', MarkdownType::class, [
                'label' => 'expert_reports.field.body',
                'help' => 'expert_reports.help.body',
                'attr' => ['rows' => 20, 'data-counter-max' => ExpertReportData::BODY_MAX],
            ])
            ->add('venueNumber', TextType::class, [
                'label' => 'expert_reports.field.venue_number',
                'help' => 'expert_reports.help.venue_number',
                'attr' => ['inputmode' => 'numeric', 'autocomplete' => 'off'],
            ])
            ->add('quote', TextareaType::class, [
                'label' => 'expert_reports.field.quote',
                'help' => 'expert_reports.help.quote',
                'required' => false,
                'attr' => ['rows' => 3, 'data-counter-max' => ExpertReportData::QUOTE_MAX],
            ])
            ->add('cover', FileType::class, [
                'label' => 'expert_reports.field.cover',
                'help' => 'expert_reports.help.cover',
                'required' => false,
                'constraints' => [$this->upload->rule()],
                'attr' => [
                    'accept' => implode(',', array_keys(SaveAuthorHandler::EXTENSIONS)),
                    'data-max-bytes' => VenuePhotoUpload::MAX_BYTES,
                    'data-max-message' => $this->translator->trans('cms.photo.too_large', [], 'validators'),
                ],
            ])
            ->add('removeCover', CheckboxType::class, [
                'label' => 'expert_reports.field.remove_cover',
                'required' => false,
            ])
            ->add('authorId', ChoiceType::class, [
                'label' => 'expert_reports.field.author',
                'choices' => $this->authors->all(),
                'choice_translation_domain' => false,
                'placeholder' => 'expert_reports.placeholder.author',
                'invalid_message' => 'cms.expert_report.author.required',
            ])
            ->add('publishedOn', DateType::class, [
                'label' => 'expert_reports.field.published_on',
                'help' => 'expert_reports.help.published_on',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'string',
                'invalid_message' => 'cms.expert_report.published_on.invalid',
            ])
            ->add('loadedAt', HiddenType::class);

        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $data = $event->getData();
            if (\is_array($data) && ($data['cover'] ?? null) instanceof UploadedFile) {
                $data['cover'] = SafeClientName::of($data['cover']);
                $event->setData($data);
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ExpertReportData::class, 'translation_domain' => 'cms']);
    }

    public function getBlockPrefix(): string
    {
        return 'expert_report';
    }
}
