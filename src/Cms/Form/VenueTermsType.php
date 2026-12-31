<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\TermOptionsQuery;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The Merkmale card (#59 D4): the Haupt-Art as a required select of `VenueKind`, one chip group per group of
 * `VenueTermsData::GROUPS` (the group `kind` holds the weitere Arten), the main setting as a select under its
 * chips (P15) and the Apéro-Location switch. Haupt-Art and Lage carry one line of help each (#86, R-49). The
 * field names `mainKind` and `kind` are the `field` of the handler's `VenueRuleViolation`s, which
 * `VenueCardSaver` puts on the child of that name.
 */
final class VenueTermsType extends VenueCardType
{
    public function __construct(
        private readonly TermOptionsQuery $termOptions,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        // The empty option keeps a browser from preselecting the first kind for a venue that has none.
        $builder->add('mainKind', EnumType::class, [
            'class' => VenueKind::class,
            'label' => 'terms.field.main_kind',
            'placeholder' => 'terms.placeholder.main_kind',
            'help' => 'terms.help.main_kind',
        ]);

        $texts = $builder->create('texts', FormType::class, ['label' => false]);
        foreach (array_keys($options['venue']->translations) as $locale) {
            $texts->add((string) $locale, VenueLocaleTermsType::class, ['label' => false]);
        }
        $builder->add($texts);

        $byGroup = $this->termOptions->byGroup();
        foreach (VenueTermsData::GROUPS as $group) {
            TermChoices::add($builder, $group, $byGroup[$group->value] ?? [], match ($group) {
                TermGroup::Kind => ['label' => 'terms.field.kinds', 'help' => 'terms.help.kinds'],
                TermGroup::Setting => ['help' => 'terms.help.setting'],
                default => [],
            });
        }

        $builder
            ->add('mainSetting', ChoiceType::class, [
                'label' => 'terms.field.main_setting',
                'required' => false,
                'placeholder' => 'terms.placeholder.main',
                'choices' => TermChoices::codes($byGroup[TermGroup::Setting->value] ?? []),
                'choice_label' => static fn (string $code): string => 'term.'.TermGroup::Setting->value.'.'.$code,
                'choice_translation_domain' => 'venues',
            ])
            ->add('aperoLocation', CheckboxType::class, [
                'label' => 'terms.field.apero_location',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefault('data_class', VenueTermsData::class);
    }
}
