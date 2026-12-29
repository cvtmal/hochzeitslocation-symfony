<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class VenuePackageType extends VenueCardType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $builder
            ->add('package', EnumType::class, ['class' => Package::class, 'label' => 'package.field.package'])
            ->add('award', EnumType::class, [
                'class' => Award::class,
                'label' => 'package.field.award',
                'required' => false,
                'placeholder' => 'package.placeholder.award',
            ])
            ->add('granted', CheckboxType::class, [
                'label' => 'package.field.granted',
                'help' => 'package.help.granted',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefault('data_class', VenuePackageData::class);
    }
}
