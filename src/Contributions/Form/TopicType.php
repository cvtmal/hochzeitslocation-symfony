<?php

declare(strict_types=1);

namespace App\Contributions\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The form of a topic, new or stored. `TopicData` decides how many question rows it has.
 */
final class TopicType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('topic', TextType::class, ['label' => 'topic.field.topic'])
            ->add('searchTerm', TextType::class, [
                'label' => 'topic.field.search_term',
                'help' => 'topic.help.search_term',
                'required' => false,
            ])
            ->add('searchesPerMonth', IntegerType::class, [
                'label' => 'topic.field.searches_per_month',
                'invalid_message' => 'contributions.topic.searches',
                'attr' => ['min' => 0, 'max' => TopicData::SEARCHES_MAX],
            ])
            ->add('wantedProfession', TextType::class, ['label' => 'topic.field.wanted_profession'])
            ->add('workingTitle', TextType::class, ['label' => 'topic.field.working_title'])
            ->add('questions', CollectionType::class, [
                'entry_type' => TextType::class,
                'entry_options' => ['label' => 'topic.field.question', 'required' => false],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => TopicData::class, 'translation_domain' => 'contributions']);
    }
}
