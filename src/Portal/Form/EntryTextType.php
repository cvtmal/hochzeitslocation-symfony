<?php

declare(strict_types=1);

namespace App\Portal\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The short text with its counter.
 */
final class EntryTextType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('summary', TextareaType::class, [
            'label' => 'entry.field.summary',
            'required' => false,
            'attr' => ['rows' => 4, 'data-counter-max' => 160],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => EntryTextData::class, 'translation_domain' => 'portal']);
    }
}
