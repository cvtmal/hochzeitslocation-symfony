<?php

declare(strict_types=1);

namespace App\Contributions\Form;

use App\Admin\Form\ComboboxType;
use App\Cms\ReadModel\AuthorChoices;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * What staff choose before the answers become a draft (#106). `venue_url` answers the options of the venue combobox;
 * without it there is no such field, because the answers name a venue.
 *
 * @extends AbstractType<TakeOverData>
 */
final class TakeOverType extends AbstractType
{
    public function __construct(
        private readonly AuthorChoices $authors,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('author', ChoiceType::class, [
            'label' => 'take_over.author',
            'choices' => $this->authors->all(),
            'choice_translation_domain' => false,
            'placeholder' => 'take_over.new_author',
            'required' => false,
        ]);
        if (null !== $options['venue_url']) {
            $builder->add('venue', ComboboxType::class, [
                'label' => 'take_over.venue',
                'help' => 'take_over.venue_help',
                'url' => $options['venue_url'],
                'attr' => ['autocomplete' => 'off'],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TakeOverData::class,
            'translation_domain' => 'contributions',
            'csrf_token_id' => 'invitation',
            'venue_url' => null,
        ]);
        $resolver->setAllowedTypes('venue_url', ['null', 'string']);
    }
}
