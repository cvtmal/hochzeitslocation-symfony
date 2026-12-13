<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Venues\ValueObject\PriceUnit;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class VenueWeddingPackageRowType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('position', IntegerType::class, [
                'label' => 'wedding_packages.field.position',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 99],
                'invalid_message' => 'cms.venue.number.invalid',
                'invalid_message_parameters' => ['{{ value }}' => ''],
            ])
            ->add('title', TextType::class, ['label' => 'wedding_packages.field.title', 'required' => false, 'attr' => ['data-counter-max' => 120]])
            ->add('price', FrancsType::class, ['label' => 'wedding_packages.field.price'])
            ->add('priceUnit', EnumType::class, [
                'class' => PriceUnit::class,
                'label' => 'wedding_packages.field.price_unit',
                'required' => false,
                'expanded' => true,
                'placeholder' => false,
            ])
            ->add('content', TextareaType::class, ['label' => 'wedding_packages.field.content', 'required' => false, 'attr' => ['rows' => 3, 'data-counter-max' => 2000]])
            ->add('minGuests', IntegerType::class, [
                'label' => 'wedding_packages.field.min_guests',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 5000],
                'invalid_message' => 'cms.venue.number.invalid',
                'invalid_message_parameters' => ['{{ value }}' => ''],
            ])
            ->add('remove', CheckboxType::class, ['label' => 'wedding_packages.field.remove', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => VenueWeddingPackageRowData::class, 'translation_domain' => 'cms']);
    }
}
