<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Venues\ValueObject\Package;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The request for a paid package on the price page. Labels are in `site/offer/_form.html.twig`, except the
 * two radios, which take the names of the paid packages (`Package` translates itself, domain `venues`). `website`
 * is the honeypot. The form sits in a page that is cached
 * for every visitor, so nothing here differs per visitor.
 */
final class PackageRequestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('package', EnumType::class, [
                'class' => Package::class,
                'choices' => PackageRequestData::requestable(),
                'expanded' => true,
                'choice_label' => static fn (Package $package): Package => $package,
                'invalid_message' => 'package_request.package.required',
            ])
            ->add('name', TextType::class, ['attr' => ['autocomplete' => 'name']])
            ->add('location', TextType::class, ['attr' => ['autocomplete' => 'organization']])
            ->add('email', EmailType::class, ['attr' => ['autocomplete' => 'email']])
            ->add('phone', TelType::class, ['required' => false, 'attr' => ['autocomplete' => 'tel']])
            ->add('message', TextareaType::class, ['required' => false, 'attr' => ['rows' => 5]])
            ->add('website', TextType::class, [
                'mapped' => false,
                'required' => false,
                'attr' => ['autocomplete' => 'off', 'tabindex' => -1],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PackageRequestData::class,
            'translation_domain' => 'portal',
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'package_request';
    }
}
