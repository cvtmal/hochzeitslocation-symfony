<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Admin\Form\MarkdownType;
use App\Cms\ReadModel\AuthorChoices;
use App\Cms\ReadModel\GuideEditorRow;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The guide editor (#80). The FAQ is fixed rows `faqRows[0…k-1]` of `GuideFaqRowType`, k =
 * `GuideData::rowCount()` of the loaded guide (option `guide`), as `VenuePartnersType`: no JS,
 * no prototype. The author select lists every author by name (`AuthorChoices`).
 */
final class GuideType extends AbstractType
{
    public function __construct(
        private readonly AuthorChoices $authors,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $guide = $options['guide'];
        \assert(null === $guide || $guide instanceof GuideEditorRow);

        $builder
            ->add('h1', TextType::class, [
                'label' => 'guides.field.h1',
                'attr' => ['data-counter-max' => GuideData::H1_MAX],
            ])
            ->add('slug', TextType::class, [
                'label' => 'guides.field.slug',
                'help' => 'guides.help.slug',
                'attr' => ['data-counter-max' => GuideData::SLUG_MAX, 'spellcheck' => 'false', 'autocomplete' => 'off'],
            ])
            ->add('title', TextType::class, [
                'label' => 'guides.field.title',
                'help' => 'guides.help.title',
                'required' => false,
                'attr' => ['data-counter-max' => GuideData::TITLE_MAX],
            ])
            ->add('metaDescription', TextType::class, [
                'label' => 'guides.field.meta_description',
                'help' => 'guides.help.meta_description',
                'required' => false,
                'attr' => ['data-counter-max' => GuideData::META_MAX],
            ])
            ->add('intro', MarkdownType::class, [
                'label' => 'guides.field.intro',
                'help' => 'guides.help.markdown',
                'required' => false,
                'attr' => ['rows' => 5, 'data-counter-max' => GuideData::INTRO_MAX],
            ])
            ->add('videoUrl', TextType::class, [
                'label' => 'guides.field.video_url',
                'help' => 'guides.help.video_url',
                'required' => false,
                'attr' => ['inputmode' => 'url', 'spellcheck' => 'false', 'autocomplete' => 'off'],
            ])
            ->add('body', MarkdownType::class, [
                'label' => 'guides.field.body',
                'help' => 'guides.help.body',
                'attr' => ['rows' => 20, 'data-counter-max' => GuideData::BODY_MAX],
            ])
            ->add('criteria', TextType::class, [
                'label' => 'guides.field.criteria',
                'help' => 'guides.help.criteria',
                'required' => false,
                'attr' => ['data-counter-max' => GuideData::CRITERIA_MAX, 'spellcheck' => 'false', 'autocomplete' => 'off'],
            ])
            ->add('listHeading', TextType::class, [
                'label' => 'guides.field.list_heading',
                'help' => 'guides.help.list_heading',
                'required' => false,
                'attr' => ['data-counter-max' => GuideData::LIST_HEADING_MAX],
            ])
            ->add('authorId', ChoiceType::class, [
                'label' => 'guides.field.author',
                'choices' => $this->authors->all(),
                'choice_translation_domain' => false,
                'placeholder' => 'guides.placeholder.author',
                'invalid_message' => 'cms.guide.author.required',
            ])
            ->add('publishedOn', DateType::class, [
                'label' => 'guides.field.published_on',
                'help' => 'guides.help.published_on',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'string',
                'invalid_message' => 'cms.guide.published_on.invalid',
            ])
            ->add('loadedAt', HiddenType::class);

        $rows = $builder->create('faqRows', FormType::class, ['label' => false]);
        for ($index = 0, $count = GuideData::rowCount($guide); $index < $count; ++$index) {
            $rows->add((string) $index, GuideFaqRowType::class, ['label' => false]);
        }
        $builder->add($rows);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => GuideData::class, 'translation_domain' => 'cms', 'guide' => null]);
        $resolver->setAllowedTypes('guide', ['null', GuideEditorRow::class]);
    }

    public function getBlockPrefix(): string
    {
        return 'guide';
    }
}
