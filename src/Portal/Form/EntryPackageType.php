<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Venues\ValueObject\Package;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One radio per package, each named by its code, so the template can put a card around it.
 */
final class EntryPackageType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('package', EnumType::class, [
            'class' => Package::class,
            'label' => 'entry.field.package',
            'expanded' => true,
            'choice_name' => static fn (Package $package): string => $package->value,
            'invalid_message' => 'package_request.package.required',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => EntryPackageData::class, 'translation_domain' => 'portal']);
    }
}
