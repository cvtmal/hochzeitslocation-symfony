<?php

declare(strict_types=1);

namespace App\Contributions\Form;

use App\Contributions\ValueObject\TopicState;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The state of a topic, set by hand. A form of its own: the state also follows the invitations, and saving the other
 * fields from a page loaded earlier would set it back.
 */
final class TopicStateType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('state', EnumType::class, [
            'label' => 'topic.field.state',
            'help' => 'topic.help.state',
            'class' => TopicState::class,
            'choice_label' => static fn (TopicState $state): string => 'topic.state.'.$state->value,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'contributions']);
    }
}
