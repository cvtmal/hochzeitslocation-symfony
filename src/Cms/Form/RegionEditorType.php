<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Admin\Form\ComboboxType;
use App\Geo\ReadModel\RegionOption;
use App\Geo\ValueObject\Canton;
use App\Geo\ValueObject\RegionType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The region editor (#76, P7). Children: name, slug, type (radios), parentId (select,
 * "keine"), mainKeyword, isLake, stated, cantons (27 chips), municipalities (the stored
 * numbers as chips, labelled "BFS-Nr. – Ort, Ort"), addTown1..3 (town comboboxes),
 * `circleRows[1..n]` (km, remove; n from the data) and `newCircleRows[1..2]` (town, km).
 * Options: `parents` (list<RegionOption>), `municipality_labels` (number → town names),
 * `town_url` (the town lookup of the comboboxes).
 */
final class RegionEditorType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $data = $builder->getData();
        \assert($data instanceof RegionData);

        /** @var list<RegionOption> $parents */
        $parents = $options['parents'];
        $parentNames = [];
        foreach ($parents as $parent) {
            $parentNames[$parent->id] = $parent->name;
        }
        /** @var array<int, string> $municipalityLabels */
        $municipalityLabels = $options['municipality_labels'];
        $townUrl = $options['town_url'];
        \assert(\is_string($townUrl));

        $builder
            ->add('name', TextType::class, [
                'label' => 'region.editor.field.name',
                'attr' => ['data-counter-max' => RegionData::MAX_NAME_LENGTH],
            ])
            ->add('slug', TextType::class, [
                'label' => 'region.editor.field.slug',
                'help' => 'region.editor.help.slug',
                'attr' => ['spellcheck' => 'false', 'autocomplete' => 'off', 'data-counter-max' => RegionData::MAX_SLUG_LENGTH],
            ])
            ->add('type', EnumType::class, [
                'class' => RegionType::class,
                'label' => 'region.editor.field.type',
                'help' => 'region.editor.help.type',
                'expanded' => true,
                'choice_label' => static fn (RegionType $type): string => 'regions.type.'.$type->value,
            ])
            ->add('parentId', ChoiceType::class, [
                'label' => 'region.editor.field.parent',
                'required' => false,
                'placeholder' => 'region.editor.placeholder.parent',
                'choices' => array_combine(array_keys($parentNames), array_keys($parentNames)),
                'choice_label' => static fn (string $id): string => $parentNames[$id] ?? $id,
                'choice_translation_domain' => false,
                'invalid_message_parameters' => ['{{ value }}' => ''],
            ])
            ->add('mainKeyword', TextType::class, [
                'label' => 'region.editor.field.main_keyword',
                'help' => 'region.editor.help.main_keyword',
                'attr' => ['data-counter-max' => RegionData::MAX_MAIN_KEYWORD_LENGTH],
            ])
            ->add('isLake', CheckboxType::class, [
                'label' => 'region.editor.field.is_lake',
                'help' => 'region.editor.help.is_lake',
                'required' => false,
            ])
            ->add('stated', CheckboxType::class, [
                'label' => 'region.editor.field.stated',
                'help' => 'region.editor.help.stated',
                'required' => false,
            ])
            ->add('cantons', ChoiceType::class, [
                'label' => 'region.editor.field.cantons',
                'help' => 'region.editor.help.cantons',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'choices' => array_combine(
                    array_map(static fn (Canton $canton): string => $canton->value, Canton::cases()),
                    array_map(static fn (Canton $canton): string => $canton->value, Canton::cases()),
                ),
                'choice_label' => static fn (string $code): string => 'canton.'.$code,
                'choice_translation_domain' => 'geo',
                'invalid_message_parameters' => ['{{ value }}' => ''],
                'attr' => ['class' => 'chips'],
            ])
            ->add('municipalities', ChoiceType::class, [
                'label' => 'region.editor.field.municipalities',
                'help' => 'region.editor.help.municipalities',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'choices' => array_combine($data->municipalities, $data->municipalities),
                'choice_label' => static fn (int $number): string => isset($municipalityLabels[$number]) ? $number.' – '.$municipalityLabels[$number] : (string) $number,
                'choice_translation_domain' => false,
                'invalid_message_parameters' => ['{{ value }}' => ''],
                'attr' => ['class' => 'chips'],
            ]);

        for ($i = 1; $i <= RegionData::ADD_TOWN_ROWS; ++$i) {
            $builder->add('addTown'.$i, ComboboxType::class, [
                'label' => 'region.editor.field.add_town',
                'label_translation_parameters' => ['number' => $i],
                'required' => false,
                'url' => $townUrl,
                'attr' => ['autocomplete' => 'off'],
            ]);
        }

        $circles = $builder->create('circleRows', FormType::class, ['label' => false]);
        foreach ($data->circleRows as $key => $circle) {
            $circles->add((string) $key, RegionCircleType::class, ['circle_label' => $circle->label]);
        }
        $newCircles = $builder->create('newCircleRows', FormType::class, ['label' => false]);
        foreach (array_keys($data->newCircleRows) as $key) {
            $newCircles->add((string) $key, RegionNewCircleType::class, ['number' => $key, 'town_url' => $townUrl]);
        }
        $builder->add($circles)->add($newCircles);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RegionData::class,
            'translation_domain' => 'cms',
            'parents' => [],
            'municipality_labels' => [],
        ]);
        $resolver->setRequired('town_url');
        $resolver->setAllowedTypes('parents', 'array');
        $resolver->setAllowedTypes('municipality_labels', 'array');
        $resolver->setAllowedTypes('town_url', 'string');
    }
}
