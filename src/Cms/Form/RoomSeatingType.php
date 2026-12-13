<?php

declare(strict_types=1);

namespace App\Cms\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One seating type's range of a room (`seating[<type>][min|max]`, #25); min ≤ max is `RoomData`'s rule.
 * With `with_min` false (#83: the apéro has a maximum only) there is no `min` child, so a sent one is a 422.
 */
final class RoomSeatingType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach ($options['with_min'] ? ['min', 'max'] : ['max'] as $bound) {
            $builder->add($bound, RoomIntegerType::class, [
                'constraints' => [new Assert\Range(notInRangeMessage: 'cms.room.capacity.range', min: 1, max: 50000)],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('with_min', true);
        $resolver->setAllowedTypes('with_min', 'bool');
    }
}
