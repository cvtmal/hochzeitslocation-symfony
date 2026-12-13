<?php

declare(strict_types=1);

namespace App\Cms\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A stored circle of the region editor (#76): its radius and "entfernen". The label and the
 * centre stay in the data (RegionCircleData) and are shown as text.
 */
final class RegionCircleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('km', NumberType::class, [
                'label' => 'region.editor.field.circle_km',
                'label_translation_parameters' => ['label' => $options['circle_label']],
                'required' => false,
                'html5' => true,
                'attr' => ['step' => 'any', 'min' => 0, 'max' => RegionData::MAX_KM],
            ])
            ->add('remove', CheckboxType::class, [
                'label' => 'region.editor.field.circle_remove',
                'label_translation_parameters' => ['label' => $options['circle_label']],
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RegionCircleData::class,
            'translation_domain' => 'cms',
            'label' => false,
        ]);
        $resolver->setRequired('circle_label');
        $resolver->setAllowedTypes('circle_label', 'string');
    }
}
