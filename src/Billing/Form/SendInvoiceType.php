<?php

declare(strict_types=1);

namespace App\Billing\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class SendInvoiceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('to', EmailType::class, ['label' => 'invoice.send.field.to'])
            ->add('subject', TextType::class, [
                'label' => 'invoice.send.field.subject',
                'attr' => ['data-counter-max' => SendInvoiceData::SUBJECT_MAX],
            ])
            ->add('text', TextareaType::class, [
                'label' => 'invoice.send.field.text',
                'help' => 'invoice.send.field.text_help',
                'attr' => ['rows' => 12],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => SendInvoiceData::class, 'translation_domain' => 'billing']);
    }
}
