<?php

declare(strict_types=1);

namespace App\Crm\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * «Laufzeit ändern», the correction of a term. Either date may be emptied.
 */
final class ContractTermType extends AbstractType
{
    public const string NAME = 'deal_term';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $date = ['widget' => 'single_text', 'input' => 'string', 'required' => false, 'invalid_message' => 'crm.property.date'];
        $builder
            ->add('startOn', DateType::class, ['label' => 'deal.activation.term.start', 'attr' => ['autofocus' => true], ...$date])
            ->add('endOn', DateType::class, ['label' => 'deal.activation.term.end', ...$date])
            ->add('expectedStartOn', HiddenType::class)
            ->add('expectedEndOn', HiddenType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ContractTermData::class, 'translation_domain' => 'crm']);
    }
}
