<?php

declare(strict_types=1);

namespace App\Portal\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The four guest numbers and the usage.
 */
final class EntryGuestsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $number = ['required' => false, 'attr' => ['min' => 1, 'max' => 50000]];
        $builder
            ->add('capacityMin', IntegerType::class, ['label' => 'entry.field.capacity_min'] + $number)
            ->add('capacityIdealMin', IntegerType::class, ['label' => 'entry.field.capacity_ideal_min'] + $number)
            ->add('capacityIdealMax', IntegerType::class, ['label' => 'entry.field.capacity_ideal_max'] + $number)
            ->add('capacityMax', IntegerType::class, ['label' => 'entry.field.capacity_max', 'help' => 'location.basics.capacity_max_help'] + $number)
            ->add('usage', ChoiceType::class, [
                'choices' => ['exclusive', 'multiple_weddings', 'wedding_and_regular'],
                'choice_label' => static fn (string $code): string => 'term.usage.'.$code,
                'choice_translation_domain' => 'venues',
                'label' => 'entry.field.usage',
                'expanded' => true,
                'required' => false,
                // A message of its own, or the placeholder would be looked up in the domain of the choices.
                'placeholder' => new TranslatableMessage('entry.placeholder.usage', [], 'portal'),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => EntryGuestsData::class, 'translation_domain' => 'portal']);
    }
}
