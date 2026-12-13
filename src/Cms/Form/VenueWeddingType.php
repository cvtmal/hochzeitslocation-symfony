<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\TermOptionsQuery;
use App\Cms\ValueObject\TriState;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\TermGroup;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The Hochzeit card. The texts are named children per locale with a row, `texts[<locale>]`; the curfew is
 * a single `HH:MM` field read and written as `H:i`. «Hotel in der Nähe» (#79) is a `DecimalTextType` like the
 * distances, so it round-trips as Postgres printed it.
 *
 * #83: `catering` (select, «Keine Angabe» = null), `corkageChf` (`FrancsType`), `overnightRooms`, `parkingSpaces`
 * (numbers) and `parkingFree` (a `TriState`) sit beside the amenity chips they tick; `usage` is a radio group.
 */
final class VenueWeddingType extends VenueCardType
{
    public function __construct(
        private readonly TermOptionsQuery $termOptions,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $builder
            ->add('capacityStanding', IntegerType::class, ['label' => 'wedding.field.capacity_standing', 'required' => false, 'attr' => ['min' => 1, 'max' => 50000]])
            ->add('party', EnumType::class, [
                'class' => PartyAllowed::class,
                'label' => 'wedding.field.party',
                'required' => false,
                'expanded' => true,
                'placeholder' => 'wedding.placeholder.unknown',
            ])
            ->add('hasCurfew', EnumType::class, [
                'class' => TriState::class,
                'label' => 'wedding.field.has_curfew',
                'required' => false,
                'expanded' => true,
                'placeholder' => false,
            ])
            ->add('curfewAt', TimeType::class, [
                'label' => 'wedding.field.curfew_at',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'string',
                'input_format' => 'H:i',
                'invalid_message' => 'cms.venue.curfew.format',
                'invalid_message_parameters' => ['{{ value }}' => ''],
            ])
            ->add('curfewExtendable', EnumType::class, [
                'class' => TriState::class,
                'label' => 'wedding.field.curfew_extendable',
                'required' => false,
                'expanded' => true,
                'placeholder' => false,
            ])
            ->add('hotelNearbyKm', DecimalTextType::class, ['label' => 'wedding.field.hotel_nearby_km', 'required' => false])
            ->add('catering', EnumType::class, [
                'class' => Catering::class,
                'label' => 'wedding.field.catering',
                'required' => false,
                'placeholder' => 'wedding.placeholder.unknown',
            ])
            ->add('corkageChf', FrancsType::class, ['label' => 'wedding.field.corkage', 'help' => 'wedding.help.corkage'])
            ->add('overnightRooms', IntegerType::class, ['label' => 'wedding.field.overnight_rooms', 'help' => 'wedding.help.overnight_rooms', 'required' => false, 'attr' => ['min' => 1, 'max' => 5000]])
            ->add('parkingSpaces', IntegerType::class, ['label' => 'wedding.field.parking_spaces', 'help' => 'wedding.help.parking_spaces', 'required' => false, 'attr' => ['min' => 1, 'max' => 100000]])
            ->add('parkingFree', EnumType::class, [
                'class' => TriState::class,
                'label' => 'wedding.field.parking_free',
                'required' => false,
                'expanded' => true,
                'placeholder' => false,
            ]);

        // With `input: string` an empty field comes back as '', which is no `H:i`.
        $builder->get('curfewAt')->addModelTransformer(new CallbackTransformer(
            static fn (?string $time): ?string => $time,
            static fn (?string $time): ?string => '' === $time ? null : $time,
        ));

        $texts = $builder->create('texts', FormType::class, ['label' => false]);
        foreach (array_keys($options['venue']->translations) as $locale) {
            $texts->add((string) $locale, VenueLocaleWeddingType::class, ['label' => false]);
        }
        $builder->add($texts);

        $byGroup = $this->termOptions->byGroup();
        foreach (VenueWeddingData::GROUPS as $group) {
            TermChoices::add($builder, $group, $byGroup[$group->value] ?? [], multiple: TermGroup::Usage !== $group);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefault('data_class', VenueWeddingData::class);
    }
}
