<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Venues\FaqEntrySet;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class VenueFaqEntryRowType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('position', IntegerType::class, [
                'label' => 'faq_entries.field.position',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 99],
                'invalid_message' => 'cms.venue.number.invalid',
                'invalid_message_parameters' => ['{{ value }}' => ''],
            ])
            ->add('question', TextType::class, [
                'label' => 'faq_entries.field.question',
                'required' => false,
                'attr' => ['data-counter-max' => FaqEntrySet::QUESTION_MAX],
            ])
            ->add('answer', TextareaType::class, [
                'label' => 'faq_entries.field.answer',
                'required' => false,
                'attr' => ['rows' => 3, 'data-counter-max' => FaqEntrySet::ANSWER_MAX],
            ])
            ->add('remove', CheckboxType::class, ['label' => 'faq_entries.field.remove', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => VenueFaqEntryRowData::class, 'translation_domain' => 'cms']);
    }
}
