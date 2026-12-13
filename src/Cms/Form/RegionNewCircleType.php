<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Admin\Form\ComboboxType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * An empty circle row of the region editor (#76): a town (combobox, select mode, the town id
 * as value) and a radius in km.
 */
final class RegionNewCircleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('town', ComboboxType::class, [
                'label' => 'region.editor.field.new_circle_town',
                'label_translation_parameters' => ['number' => $options['number']],
                'required' => false,
                'url' => $options['town_url'],
                'attr' => ['autocomplete' => 'off'],
            ])
            ->add('km', NumberType::class, [
                'label' => 'region.editor.field.new_circle_km',
                'label_translation_parameters' => ['number' => $options['number']],
                'required' => false,
                'html5' => true,
                'attr' => ['step' => 'any', 'min' => 0, 'max' => RegionData::MAX_KM],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RegionNewCircleData::class,
            'translation_domain' => 'cms',
            'label' => false,
        ]);
        $resolver->setRequired(['number', 'town_url']);
        $resolver->setAllowedTypes('number', 'int');
        $resolver->setAllowedTypes('town_url', 'string');
    }
}
