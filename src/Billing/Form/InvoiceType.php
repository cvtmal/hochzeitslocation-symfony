<?php

declare(strict_types=1);

namespace App\Billing\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * The form of an invoice, new or stored (`stored: true` adds the token of the stale check). `InvoiceData` decides how
 * many rows it has; a posted row beyond them is refused as an extra field.
 */
final class InvoiceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('customerName', TextType::class, ['label' => 'invoice.form.customer_name'])
            ->add('customerStreet', TextType::class, ['label' => 'invoice.form.customer_street'])
            ->add('customerPostcode', TextType::class, ['label' => 'invoice.form.customer_postcode'])
            ->add('customerCity', TextType::class, ['label' => 'invoice.form.customer_city'])
            ->add('customerEmail', EmailType::class, ['label' => 'invoice.form.customer_email', 'required' => false])
            ->add('title', TextType::class, ['label' => 'invoice.form.title', 'attr' => ['data-counter-max' => 80]])
            ->add('issuedOn', DateType::class, self::day('invoice.form.issued_on'))
            ->add('dueOn', DateType::class, self::day('invoice.form.due_on'))
            ->add('lines', CollectionType::class, [
                'entry_type' => InvoiceLineType::class,
                'entry_options' => ['label' => false],
                'label' => false,
                'error_bubbling' => false,
            ]);

        if (true === $options['stored']) {
            $builder->add('loadedAt', HiddenType::class, [
                'invalid_message' => 'billing.invoice.loaded_at',
                'invalid_message_parameters' => ['{{ value }}' => ''],
                'constraints' => [new NotBlank(message: 'billing.invoice.loaded_at')],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => InvoiceData::class, 'translation_domain' => 'billing', 'stored' => false]);
        $resolver->setAllowedTypes('stored', 'bool');
    }

    /**
     * @return array<string, mixed>
     */
    private static function day(string $label): array
    {
        return [
            'label' => $label,
            'widget' => 'single_text',
            'input' => 'string',
            'invalid_message' => 'billing.invoice.day',
            // The ICU formatter throws on invalid UTF-8 in a parameter.
            'invalid_message_parameters' => ['{{ value }}' => ''],
        ];
    }
}
