<?php

declare(strict_types=1);

namespace App\Billing\Form;

use App\Admin\Form\ChfTextType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * No field is marked as required: a row may stay empty.
 */
final class InvoiceLineType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('text', TextareaType::class, [
                'label' => 'invoice.form.line.text',
                'required' => false,
                'attr' => ['rows' => 2, 'data-counter-max' => InvoiceLineData::TEXT_MAX_LENGTH],
            ])
            ->add('quantity', IntegerType::class, [
                'label' => 'invoice.form.line.quantity',
                'required' => false,
                'invalid_message' => 'billing.invoice.quantity',
                // The ICU formatter throws on invalid UTF-8 in a parameter.
                'invalid_message_parameters' => ['{{ value }}' => ''],
                'attr' => ['min' => 1, 'max' => InvoiceLineData::QUANTITY_MAX],
            ])
            ->add('unitPrice', ChfTextType::class, [
                'label' => 'invoice.form.line.unit_price',
                'required' => false,
                'invalid_message' => 'billing.invoice.unit_price',
                'invalid_message_parameters' => ['{{ value }}' => ''],
            ]);

        // A browser posts a line break as two characters, which the counter and the stored text have as one.
        $builder->get('text')->addModelTransformer(new CallbackTransformer(
            static fn (?string $text): ?string => $text,
            static fn (?string $text): ?string => null === $text ? null : str_replace("\r\n", "\n", $text),
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => InvoiceLineData::class, 'translation_domain' => 'billing', 'error_bubbling' => false]);
    }
}
