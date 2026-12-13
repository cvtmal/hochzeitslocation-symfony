<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Venues\ValueObject\PriceLevel;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The Preise card (#70). The view carries the venue's `package` (the notice says what it hides) and
 * `computed_level`, true while a Menü-ab price is entered, so the card says the level is computed from it.
 */
final class VenuePricesType extends VenueCardType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $builder
            ->add('roomRentFrom', FrancsType::class, ['label' => 'prices.field.room_rent_from'])
            ->add('roomRentTo', FrancsType::class, ['label' => 'prices.field.room_rent_to'])
            ->add('menuFrom', FrancsType::class, ['label' => 'prices.field.menu_from', 'help' => 'prices.help.menu_from'])
            ->add('minimumSpend', FrancsType::class, ['label' => 'prices.field.minimum_spend'])
            ->add('externalCatererFee', FrancsType::class, ['label' => 'prices.field.external_caterer_fee', 'help' => 'prices.help.external_caterer_fee'])
            ->add('priceLevel', EnumType::class, [
                'class' => PriceLevel::class,
                'label' => 'prices.field.price_level',
                'required' => false,
                'expanded' => true,
                'placeholder' => 'wedding.placeholder.unknown',
            ]);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $venue = $options['venue'];
        \assert($venue instanceof VenueEdit);
        $data = $form->getData();

        $view->vars['package'] = $venue->header->package;
        $view->vars['computed_level'] = $data instanceof VenuePricesData && null !== $data->menuFrom;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefault('data_class', VenuePricesData::class);
    }
}
