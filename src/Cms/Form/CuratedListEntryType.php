<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Admin\Form\MarkdownType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The text of one entry of Die schönsten (#81) and the entry's stale token.
 */
final class CuratedListEntryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('loadedAt', HiddenType::class)
            ->add('text', MarkdownType::class, [
                'label' => 'curated.field.text',
                'help' => 'curated.help.text',
                'attr' => ['rows' => 10, 'data-counter-max' => CuratedListAddData::MAX_TEXT_LENGTH],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CuratedListEntryData::class, 'translation_domain' => 'cms']);
    }
}
