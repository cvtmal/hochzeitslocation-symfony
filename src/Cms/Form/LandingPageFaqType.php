<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Admin\Form\MarkdownType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One FAQ row of the landing editor (#76): question and Markdown answer.
 */
final class LandingPageFaqType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('question', TextType::class, [
                'label' => 'landing.editor.field.faq_question',
                'label_translation_parameters' => ['number' => $options['number']],
                'required' => false,
                'attr' => ['data-counter-max' => LandingPageData::MAX_QUESTION_LENGTH],
            ])
            ->add('answer', MarkdownType::class, [
                'label' => 'landing.editor.field.faq_answer',
                'label_translation_parameters' => ['number' => $options['number']],
                'required' => false,
                'attr' => ['rows' => 3, 'data-counter-max' => LandingPageData::MAX_TEXT_LENGTH],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => LandingPageFaqData::class,
            'translation_domain' => 'cms',
            'label' => false,
        ]);
        $resolver->setRequired('number');
        $resolver->setAllowedTypes('number', 'int');
    }
}
