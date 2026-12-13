<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Admin\Form\ComboboxType;
use App\Admin\Form\MarkdownType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The add card of Die schönsten (#81): a venue combobox on `admin_api_cms_curated_venues`
 * (`venue_url`) and the text. It posts to `admin_curated_list_add` (PRG).
 */
final class CuratedListAddType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('venue', ComboboxType::class, [
                'label' => 'curated.field.venue',
                'help' => 'curated.help.venue',
                'url' => $options['venue_url'],
                'attr' => ['autocomplete' => 'off'],
            ])
            ->add('text', MarkdownType::class, [
                'label' => 'curated.field.text',
                'help' => 'curated.help.text',
                'attr' => ['rows' => 6, 'data-counter-max' => CuratedListAddData::MAX_TEXT_LENGTH],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CuratedListAddData::class, 'translation_domain' => 'cms']);
        $resolver->setRequired('venue_url');
        $resolver->setAllowedTypes('venue_url', 'string');
    }
}
