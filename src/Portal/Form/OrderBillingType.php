<?php

declare(strict_types=1);

namespace App\Portal\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class OrderBillingType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('company', TextType::class, ['label' => 'entry.order.field.company', 'attr' => ['autocomplete' => 'organization']])
            ->add('street', TextType::class, ['label' => 'entry.order.field.street', 'attr' => ['autocomplete' => 'street-address']])
            ->add('postcode', TextType::class, ['label' => 'entry.order.field.postcode', 'attr' => ['autocomplete' => 'postal-code', 'inputmode' => 'numeric']])
            ->add('town', TextType::class, ['label' => 'entry.order.field.town', 'attr' => ['autocomplete' => 'address-level2']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => OrderBillingData::class, 'translation_domain' => 'portal']);
    }
}
