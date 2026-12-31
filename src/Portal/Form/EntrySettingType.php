<?php

declare(strict_types=1);

namespace App\Portal\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One tile per Lage: the codes of the term group `setting` (pinned by a test).
 *
 * @extends AbstractType<EntrySettingData>
 */
final class EntrySettingType extends AbstractType
{
    public const array CODES = ['lake', 'mountains', 'forest', 'river', 'city', 'countryside'];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('mainSetting', ChoiceType::class, [
            'choices' => self::CODES,
            'choice_label' => static fn (string $code): string => 'term.setting.'.$code,
            'choice_translation_domain' => 'venues',
            'label' => 'entry.field.setting',
            'expanded' => true,
            'required' => false,
            'placeholder' => false,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => EntrySettingData::class, 'translation_domain' => 'portal']);
    }
}
