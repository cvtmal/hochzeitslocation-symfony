<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\Form\VenueCardType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class VenueCapacityType extends VenueCardType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $number = ['translation_domain' => 'portal', 'attr' => ['min' => 1, 'max' => 50000]];
        $builder
            ->add('capacityMin', IntegerType::class, ['label' => 'location.basics.capacity_min', 'required' => false] + $number)
            ->add('capacityIdealMin', IntegerType::class, ['label' => 'location.basics.capacity_ideal_min', 'required' => false] + $number)
            ->add('capacityIdealMax', IntegerType::class, ['label' => 'location.basics.capacity_ideal_max', 'required' => false] + $number)
            ->add('capacityMax', IntegerType::class, ['label' => 'location.basics.capacity_max', 'help' => 'location.basics.capacity_max_help'] + $number);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefault('data_class', VenueCapacityData::class);
    }
}
