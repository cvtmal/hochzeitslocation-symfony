<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Admin\Form\MarkdownType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One FAQ row of the guide editor (#80), the shape of `VenuePartnerRowType`.
 */
final class GuideFaqRowType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('position', IntegerType::class, [
                'label' => 'guides.field.faq_position',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 99],
                'invalid_message' => 'cms.venue.number.invalid',
                'invalid_message_parameters' => ['{{ value }}' => ''],
            ])
            ->add('question', TextType::class, [
                'label' => 'guides.field.faq_question',
                'required' => false,
                'attr' => ['data-counter-max' => GuideFaqRowData::QUESTION_MAX],
            ])
            ->add('answer', MarkdownType::class, [
                'label' => 'guides.field.faq_answer',
                'required' => false,
                'attr' => ['rows' => 4, 'data-counter-max' => GuideFaqRowData::ANSWER_MAX],
            ])
            ->add('remove', CheckboxType::class, ['label' => 'guides.field.faq_remove', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => GuideFaqRowData::class, 'translation_domain' => 'cms']);
    }
}
