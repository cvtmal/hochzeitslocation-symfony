<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Venues\ValueObject\VenueKind;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One tile per Art, the common ones first.
 *
 * @extends AbstractType<EntryKindData>
 */
final class EntryKindType extends AbstractType
{
    private const array KINDS = [
        VenueKind::Hall,
        VenueKind::Restaurant,
        VenueKind::FarmBarn,
        VenueKind::Castle,
        VenueKind::Ship,
        VenueKind::IndustrialLoft,
        VenueKind::Winery,
        VenueKind::Hotel,
        VenueKind::Villa,
        VenueKind::GardenPavilion,
        VenueKind::MountainLodge,
        VenueKind::MonasteryChapel,
        VenueKind::Special,
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('mainKind', EnumType::class, [
            'class' => VenueKind::class,
            'choices' => self::KINDS,
            'label' => 'entry.field.kind',
            'expanded' => true,
            'required' => false,
            'placeholder' => false,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => EntryKindData::class, 'translation_domain' => 'portal']);
    }
}
