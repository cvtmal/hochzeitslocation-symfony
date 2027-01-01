<?php

declare(strict_types=1);

namespace App\Billing\Form;

use App\Billing\ValueObject\AccountIds;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Range;

/**
 * The client of the connection, the token and the seven ids. An id is a number field, and a select once `choices` holds what the billing system
 * offers for it.
 */
final class BillingSettingsType extends AbstractType
{
    private const int LARGEST_ID = 2147483647;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach (['clientId' => 'client_id', 'clientSecret' => 'client_secret'] as $field => $name) {
            $builder->add($field, TextType::class, [
                'label' => 'settings.field.'.$name,
                'required' => false,
                'attr' => ['autocomplete' => 'off', 'spellcheck' => 'false'],
            ]);
        }

        $builder->add('apiToken', TextareaType::class, [
            'label' => 'settings.field.api_token',
            'help' => 'settings.field.api_token_help',
            'required' => false,
            'attr' => ['rows' => 4, 'autocomplete' => 'off', 'spellcheck' => 'false'],
        ]);

        /** @var array<string, array<array-key, string>> $choices */
        $choices = $options['choices'];

        foreach (array_keys((new AccountIds())->toArray()) as $name) {
            $field = [
                'label' => 'settings.field.'.$name,
                'property_path' => 'ids['.$name.']',
                'required' => false,
                'constraints' => [new Range(notInRangeMessage: 'billing.settings.id', min: 1, max: self::LARGEST_ID)],
            ];
            $labels = $choices[$name] ?? [];

            if ([] === $labels) {
                $builder->add($name, IntegerType::class, [
                    ...$field,
                    'invalid_message' => 'billing.settings.id',
                    'attr' => ['min' => 1],
                ]);

                continue;
            }

            // The ids are the choices, so two records with the same label both stay.
            $builder->add($name, ChoiceType::class, [
                ...$field,
                'choices' => array_map(intval(...), array_keys($labels)),
                'choice_label' => static fn (int $id): string => \sprintf('%s (%d)', $labels[$id], $id),
                'choice_translation_domain' => false,
                'placeholder' => 'settings.field.choose',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => BillingSettingsData::class, 'translation_domain' => 'billing', 'choices' => []]);
        $resolver->setAllowedTypes('choices', 'array');
    }
}
