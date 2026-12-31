<?php

declare(strict_types=1);

namespace App\Contributions\Form;

use App\Admin\Form\ComboboxType;
use App\Contributions\ValueObject\Profession;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The form of a new invitation. `venue_url` answers the options of the venue combobox; without it the form is that of
 * a guide, whose topic says what it is about, and has neither profession nor venue.
 */
final class InvitationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'invitation.field.name',
                'attr' => ['autocomplete' => 'off'],
            ])
            ->add('email', EmailType::class, [
                'label' => 'invitation.field.email',
                'help' => 'invitation.help.email',
                'required' => false,
                'attr' => ['autocomplete' => 'off'],
            ]);
        if (null !== $options['venue_url']) {
            $builder->add('profession', EnumType::class, [
                'label' => 'invitation.field.profession',
                'class' => Profession::class,
                'choice_label' => static fn (Profession $profession): string => 'profession.'.$profession->value,
                'placeholder' => 'invitation.placeholder.profession',
                'required' => false,
            ])
            ->add('venue', ComboboxType::class, [
                'label' => 'invitation.field.venue',
                'help' => 'invitation.help.venue',
                'url' => $options['venue_url'],
                'required' => false,
                'attr' => ['autocomplete' => 'off'],
            ]);
        }
        $builder->add('note', TextareaType::class, [
            'label' => 'invitation.field.note',
            'help' => 'invitation.help.note',
            'required' => false,
            'attr' => ['rows' => 4],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => InvitationData::class, 'translation_domain' => 'contributions', 'venue_url' => null]);
        $resolver->setAllowedTypes('venue_url', ['null', 'string']);
    }
}
