<?php

declare(strict_types=1);

namespace App\Billing\Form;

use App\Admin\Form\ComboboxType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Whose invoice it is: a GET form, so the choice is `?company=<id>`, the address that the button on a Location has too.
 */
final class PickCompanyType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('company', ComboboxType::class, ['label' => 'invoice.new.company', 'url' => $options['company_url']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'billing', 'method' => 'GET', 'csrf_protection' => false]);
        $resolver->setRequired('company_url');
        $resolver->setAllowedTypes('company_url', 'string');
    }
}
