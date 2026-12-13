<?php

declare(strict_types=1);

namespace App\Cms\Form;

use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The Rechnung card (#79): two internal fields; the template says that neither is public.
 */
final class VenueBillingType extends VenueCardType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $builder
            ->add('legalName', TextType::class, [
                'label' => 'billing.field.legal_name',
                'required' => false,
                'attr' => ['data-counter-max' => 150],
            ])
            ->add('billingAddress', TextareaType::class, [
                'label' => 'billing.field.address',
                'help' => 'billing.help.address',
                'required' => false,
                'attr' => ['rows' => 4, 'data-counter-max' => 500],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefault('data_class', VenueBillingData::class);
    }
}
