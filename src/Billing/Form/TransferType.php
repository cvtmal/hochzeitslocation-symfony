<?php

declare(strict_types=1);

namespace App\Billing\Form;

use App\Billing\ValueObject\Customer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Which customer of the billing system gets the invoice. With `hits` null the linked one stays and there is no choice.
 */
final class TransferType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('linked', HiddenType::class, ['required' => false]);

        /** @var list<Customer>|null $hits */
        $hits = $options['hits'];
        if (null === $hits) {
            return;
        }

        $labels = [TransferData::NEW_CUSTOMER => $this->translator->trans('invoice.transfer.new_customer', [], 'billing')];
        foreach ($hits as $customer) {
            $labels[$customer->reference] = self::label($customer);
        }

        $builder->add('customer', ChoiceType::class, [
            'label' => 'invoice.transfer.customer',
            'expanded' => true,
            // The references are the choices, so two customers with the same label both stay.
            'choices' => [...array_map(static fn (Customer $customer): string => $customer->reference, $hits), TransferData::NEW_CUSTOMER],
            'choice_label' => static fn (string $value): string => $labels[$value],
            'choice_translation_domain' => false,
            'invalid_message' => 'billing.transfer.customer',
            'attr' => ['class' => 'billing-choices'],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TransferData::class,
            'translation_domain' => 'billing',
            'hits' => null,
            'validation_groups' => static fn (Options $options): array => null === $options['hits'] ? ['Default'] : ['Default', 'choice'],
            // A colleague may have linked a customer since the page offered a choice. The handler then keeps that link.
            'allow_extra_fields' => true,
        ]);
        $resolver->setAllowedTypes('hits', ['array', 'null']);
    }

    private static function label(Customer $customer): string
    {
        return implode(' · ', array_filter([
            $customer->name,
            implode(', ', array_filter([$customer->street, trim($customer->postcode.' '.$customer->city)])),
            $customer->email,
        ]));
    }
}
