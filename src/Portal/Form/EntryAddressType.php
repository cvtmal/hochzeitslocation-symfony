<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Admin\Form\ComboboxType;
use App\Geo\ValueObject\Canton;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Name, street and town, nothing required: a draft may stay empty.
 *
 * @extends AbstractType<EntryAddressData>
 */
final class EntryAddressType extends AbstractType
{
    public function __construct(private readonly UrlGeneratorInterface $urls)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'entry.field.name', 'required' => false])
            ->add('street', TextType::class, ['label' => 'entry.field.street', 'required' => false])
            ->add('town', ComboboxType::class, [
                'label' => 'entry.field.town',
                'required' => false,
                'url' => $this->urls->generate('portal_api_towns'),
                'free_text' => true,
                'attr' => ['autocomplete' => 'off'],
            ])
            ->add('canton', EnumType::class, [
                'class' => Canton::class,
                'label' => 'entry.field.canton',
                'required' => false,
                'placeholder' => 'entry.placeholder.canton',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => EntryAddressData::class, 'translation_domain' => 'portal']);
    }
}
