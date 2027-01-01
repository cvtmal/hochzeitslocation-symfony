<?php

declare(strict_types=1);

namespace App\Crm\Form;

use App\Admin\Form\ChfTextType;
use App\Crm\ValueObject\DealProperty;
use App\Venues\ValueObject\Package;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * «Gewonnen» on the deal page: what was sold and for how much. The board's twin is `DealBoardIsland.vue`. Both fields
 * follow an inline edit of the deal (`crm-record.js`), or the win would store the values of the page load again.
 */
final class DealWinType extends AbstractType
{
    public const string NAME = 'deal_win';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('package', EnumType::class, [
                'class' => Package::class,
                'choices' => DealProperty::packages(),
                'label' => 'deal.property.package',
                'placeholder' => 'deal.win.package_choose',
                'invalid_message' => 'crm.deal.package',
                'attr' => ['autofocus' => true, 'data-crm-follow' => 'package'],
            ])
            ->add('amount', ChfTextType::class, ['label' => 'deal.start.amount', 'attr' => ['data-crm-follow' => 'amount']])
            ->add('expected', HiddenType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DealWinData::class, 'translation_domain' => 'crm']);
    }
}
