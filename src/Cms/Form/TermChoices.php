<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\TermOption;
use App\Venues\ValueObject\TermGroup;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * The chip group of one term group, shared by the Merkmale and Hochzeit cards: codes in `position` order,
 * labels from `venues` (`term.<group>.<code>`), stored under `terms[<group>]` of the data class.
 *
 * With `$multiple` false (#83 P-10, the usage) the group is one radio per code plus «Keine Angabe»
 * (`venues` `term_choice.unknown`, the placeholder, value ''), bound to the data class's property named
 * after the group as a `?string`; the data class turns it into the command's list.
 *
 * A group with more than `COLLAPSE_ABOVE` options (#86 P-9) gets the block prefix `collapsible_choice`: the
 * admin form theme renders it as a `<details>` that opens on demand and names how many chips are ticked.
 */
final class TermChoices
{
    public const int COLLAPSE_ABOVE = 8;

    /**
     * @param list<TermOption>     $options
     * @param array<string, mixed> $overrides field options that replace the defaults, a `cms` label for example
     */
    public static function add(FormBuilderInterface $builder, TermGroup $group, array $options, array $overrides = [], bool $multiple = true): void
    {
        $single = $multiple ? [] : [
            'property_path' => $group->value,
            'multiple' => false,
            'placeholder' => 'term_choice.unknown',
        ];
        $builder->add($group->value, ChoiceType::class, $overrides + $single + [
            'label' => $group,
            'property_path' => 'terms['.$group->value.']',
            'multiple' => true,
            'expanded' => true,
            'required' => false,
            'choices' => self::codes($options),
            'choice_label' => static fn (string $code): string => 'term.'.$group->value.'.'.$code,
            'choice_translation_domain' => 'venues',
            'attr' => ['class' => 'chips'],
        ] + (\count($options) > self::COLLAPSE_ABOVE ? ['block_prefix' => 'collapsible_choice'] : []));
    }

    /**
     * @param list<TermOption> $options
     *
     * @return array<string, string>
     */
    public static function codes(array $options): array
    {
        $codes = array_map(static fn (TermOption $option): string => $option->code, $options);

        return array_combine($codes, $codes);
    }
}
