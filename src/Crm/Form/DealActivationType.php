<?php

declare(strict_types=1);

namespace App\Crm\Form;

use App\Crm\ValueObject\ContractPeriod;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * «Paket aktivieren»: when the term starts and how many months it runs. `js/admin/term-end.js` shows the end while the
 * two are typed; the server computes its own (`ContractPeriod::ofMonths()`).
 */
final class DealActivationType extends AbstractType
{
    public const string NAME = 'deal_activate';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('startOn', DateType::class, [
                'label' => 'deal.activation.activate.start',
                'widget' => 'single_text',
                'input' => 'string',
                'invalid_message' => 'crm.property.date',
                'attr' => ['autofocus' => true, 'data-term-start' => ''],
            ])
            ->add('months', IntegerType::class, [
                'label' => 'deal.activation.activate.months',
                'invalid_message' => 'crm.deal.months',
                'attr' => ['min' => ContractPeriod::MIN_MONTHS, 'max' => ContractPeriod::MAX_MONTHS, 'data-term-months' => ''],
            ])
            ->add('expected', HiddenType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DealActivationData::class, 'translation_domain' => 'crm']);
    }
}
