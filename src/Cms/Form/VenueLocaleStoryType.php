<?php

declare(strict_types=1);

namespace App\Cms\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class VenueLocaleStoryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $attr = ['rows' => 3, 'data-counter-max' => VenueLocaleStoryData::MAX_LENGTH];
        $builder
            ->add('answerUnique', TextareaType::class, ['label' => 'story.field.answer_unique', 'required' => false, 'attr' => $attr])
            ->add('answerPhotoSpot', TextareaType::class, ['label' => 'story.field.answer_photo_spot', 'required' => false, 'attr' => $attr])
            ->add('answerTip', TextareaType::class, ['label' => 'story.field.answer_tip', 'required' => false, 'attr' => $attr]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => VenueLocaleStoryData::class, 'translation_domain' => 'cms']);
    }
}
