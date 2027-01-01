<?php

declare(strict_types=1);

namespace App\Crm\Form;

use App\Crm\ValueObject\LostReason;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A move on a deal record (N8): the phase bar posts `stage` and `expected`, the dialog «Verloren» the reason too. `stages`
 * lists the codes, from the rows. That a lost stage needs a reason is the handler's rule.
 */
final class DealStageType extends AbstractType
{
    public const string NAME = 'deal_stage';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var list<string> $stages */
        $stages = $options['stages'];

        $builder
            ->add('stage', ChoiceType::class, [
                'choices' => array_combine($stages, $stages),
            ])
            ->add('lostReason', EnumType::class, [
                'class' => LostReason::class,
                'label' => 'deal.record.lost.reason',
                'required' => true,
                'placeholder' => 'deal.board.lost.choose',
            ])
            ->add('expected', HiddenType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DealStageData::class, 'translation_domain' => 'crm']);
        $resolver->setRequired('stages');
        $resolver->setAllowedTypes('stages', 'array');
    }
}
