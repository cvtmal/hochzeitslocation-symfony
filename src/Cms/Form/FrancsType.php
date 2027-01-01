<?php

declare(strict_types=1);

namespace App\Cms\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A whole-franc amount of the #70 cards (plan P5): an `IntegerType` without grouping, shown by the admin theme's
 * `money_widget` with the CHF addon (block prefix `money`). The data class converts to Rappen. Not `Admin\Form\ChfTextType`:
 * Cms may not use Crm, and these amounts have no centimes.
 *
 * Digits only: `IntegerType` without grouping reads in `en` and would take `150,50` or `1,500` for some integer, and
 * an amount must never change silently. Its own transformer still parses what passes.
 */
final class FrancsType extends AbstractType
{
    private const string DIGITS = '/\A\s*-?\d+\s*\z/';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Added after IntegerType's, so it runs first on submit.
        $builder->addViewTransformer(new CallbackTransformer(
            static fn (mixed $value): mixed => $value,
            static function (mixed $value): mixed {
                if (\is_string($value) && '' !== trim($value) && 1 !== preg_match(self::DIGITS, $value)) {
                    throw new TransformationFailedException('Not a whole number of francs.');
                }

                return $value;
            },
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'required' => false,
            'grouping' => false,
            'attr' => ['inputmode' => 'numeric'],
            'invalid_message' => 'cms.venue.price.francs',
            'invalid_message_parameters' => ['{{ value }}' => ''],
        ]);
    }

    public function getParent(): string
    {
        return IntegerType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'money';
    }
}
