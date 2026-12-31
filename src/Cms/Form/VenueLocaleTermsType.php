<?php

declare(strict_types=1);

namespace App\Cms\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class VenueLocaleTermsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('customKind', TextType::class, [
            'label' => 'terms.field.custom_kind',
            'help' => 'terms.help.custom_kind',
            'required' => false,
            'attr' => ['data-counter-max' => 60],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => VenueLocaleTermsData::class, 'translation_domain' => 'cms']);
    }
}
