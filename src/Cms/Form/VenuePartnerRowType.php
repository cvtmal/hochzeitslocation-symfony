<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Venues\ValueObject\PartnerCategory;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class VenuePartnerRowType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('position', IntegerType::class, [
                'label' => 'partners.field.position',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 99],
                'invalid_message' => 'cms.venue.number.invalid',
                'invalid_message_parameters' => ['{{ value }}' => ''],
            ])
            ->add('category', EnumType::class, [
                'class' => PartnerCategory::class,
                'label' => 'partners.field.category',
                'required' => false,
                'placeholder' => 'partners.placeholder.category',
                'invalid_message_parameters' => ['{{ value }}' => ''],
            ])
            ->add('name', TextType::class, ['label' => 'partners.field.name', 'required' => false, 'attr' => ['data-counter-max' => 120]])
            ->add('website', UrlType::class, ['label' => 'partners.field.website', 'required' => false, 'default_protocol' => 'https'])
            ->add('remove', CheckboxType::class, ['label' => 'partners.field.remove', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => VenuePartnerRowData::class, 'translation_domain' => 'cms']);
    }
}
