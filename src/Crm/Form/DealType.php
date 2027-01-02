<?php

declare(strict_types=1);

namespace App\Crm\Form;

use App\Admin\Form\ChfTextType;
use App\Admin\Form\ComboboxType;
use App\Crm\ValueObject\DealProperty;
use App\Venues\ValueObject\Package;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The dialog "Deal starten" (S37). `company_url` is the address of the Location search; null means the Location is
 * fixed and the form has no field for it. The package offers Standard and Premium only (D6); it and the
 * price may stay open, which is the default.
 */
final class DealType extends AbstractType
{
    public const string NAME = 'deal_start';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $url = $options['company_url'];
        if (null !== $url) {
            $builder->add('company', ComboboxType::class, ['label' => 'deal.start.company', 'url' => $url, 'attr' => ['autofocus' => true]]);
        }
        $builder
            ->add('package', EnumType::class, [
                'class' => Package::class,
                'choices' => DealProperty::packages(),
                'label' => 'deal.property.package',
                'required' => false,
                'placeholder' => 'deal.start.package_open',
                'invalid_message' => 'crm.deal.package',
                'attr' => null === $url ? ['autofocus' => true] : [],
            ])
            ->add('amount', ChfTextType::class, ['label' => 'deal.start.amount', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DealData::class, 'translation_domain' => 'crm']);
        $resolver->setRequired('company_url');
        $resolver->setAllowedTypes('company_url', ['null', 'string']);
    }
}
