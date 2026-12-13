<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Admin\Form\MarkdownType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One section row of the landing editor (#76): heading and Markdown body.
 */
final class LandingPageSectionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('heading', TextType::class, [
                'label' => 'landing.editor.field.section_heading',
                'label_translation_parameters' => ['number' => $options['number']],
                'required' => false,
                'attr' => ['data-counter-max' => LandingPageData::MAX_HEADING_LENGTH],
            ])
            ->add('body', MarkdownType::class, [
                'label' => 'landing.editor.field.section_body',
                'label_translation_parameters' => ['number' => $options['number']],
                'required' => false,
                'attr' => ['rows' => 6, 'data-counter-max' => LandingPageData::MAX_TEXT_LENGTH],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => LandingPageSectionData::class,
            'translation_domain' => 'cms',
            'label' => false,
        ]);
        $resolver->setRequired('number');
        $resolver->setAllowedTypes('number', 'int');
    }
}
