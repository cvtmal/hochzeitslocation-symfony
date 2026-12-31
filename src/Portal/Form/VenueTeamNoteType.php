<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\Form\VenueCardType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class VenueTeamNoteType extends VenueCardType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $builder->add('teamNote', TextareaType::class, [
            'label' => 'location.team_note.label',
            'help' => 'location.team_note.help',
            'translation_domain' => 'portal',
            'required' => false,
            'attr' => ['rows' => 4, 'data-counter-max' => 1000],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefault('data_class', VenueTeamNoteData::class);
    }
}
