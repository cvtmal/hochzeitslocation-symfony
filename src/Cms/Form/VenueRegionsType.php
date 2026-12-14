<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Geo\ReadModel\RegionList;
use App\Venues\ValueObject\VenueRegionSource;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The Regionen card (#60), staff; managers with `staff: false` (#86, S20). The chips are the
 * regions that can be stated, plus those the venue has stated although the mark was taken off the region since;
 * the primary select holds the venue's regions and every region that can be stated, so a region ticked in the
 * same save can be chosen. Values are region ids, labels the regions' names (no catalogue). The view carries
 * the venue's rows as `venue_regions` for the card's list.
 *
 * `staff` (#86 P-8): staff's card, the default, also sets the primary region and its lock. A manager's
 * (`staff: false`, `/konto`) only states regions; `VenueRegionsData::from()` keeps a locked primary, so the
 * command sends it back unchanged. A crafted `primary` is then an extra field, a 422.
 */
final class VenueRegionsType extends VenueCardType
{
    public function __construct(
        private readonly RegionList $regions,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $venue = $options['venue'];
        \assert($venue instanceof VenueEdit);

        $stated = [];
        foreach ($this->regions->stated() as $option) {
            $stated[$option->id] = $option->name;
        }
        $primary = $stated;
        foreach ($venue->regions as $region) {
            if (VenueRegionSource::Stated->value === $region->source) {
                $stated[$region->id] = $region->name;
            }
            $primary[$region->id] = $region->name;
        }
        $label = static fn (string $id): string => $primary[$id] ?? $id;

        $builder
            ->add('stated', ChoiceType::class, [
                'label' => 'regions.field.stated',
                'help' => 'regions.help.stated',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'choices' => self::byName($stated),
                'choice_label' => $label,
                'choice_translation_domain' => false,
                'invalid_message_parameters' => ['{{ value }}' => ''],
                'attr' => ['class' => 'chips'],
            ]);
        if (!$options['staff']) {
            return;
        }
        $builder
            ->add('primary', ChoiceType::class, [
                'label' => 'regions.field.primary',
                'required' => false,
                'placeholder' => 'regions.placeholder.primary',
                'choices' => self::byName($primary),
                'choice_label' => $label,
                'choice_translation_domain' => false,
                'invalid_message_parameters' => ['{{ value }}' => ''],
            ])
            ->add('primaryLocked', CheckboxType::class, [
                'label' => 'regions.field.primary_locked',
                'help' => 'regions.help.primary_locked',
                'required' => false,
            ]);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $venue = $options['venue'];
        \assert($venue instanceof VenueEdit);

        $view->vars['venue_regions'] = $venue->regions;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefaults([
            'data_class' => VenueRegionsData::class,
            'staff' => true,
        ]);
        $resolver->setAllowedTypes('staff', 'bool');
    }

    /**
     * @param array<string, string> $names region id → name
     *
     * @return array<string, string> id → id, ordered by name, then id
     */
    private static function byName(array $names): array
    {
        $ids = array_keys($names);
        usort($ids, static fn (string $a, string $b): int => [$names[$a], $a] <=> [$names[$b], $b]);

        return array_combine($ids, $ids);
    }
}
