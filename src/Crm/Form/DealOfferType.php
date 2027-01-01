<?php

declare(strict_types=1);

namespace App\Crm\Form;

use App\Admin\Form\MarkdownType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The dialog «Angebot senden» (S38). `contacts` maps the id of each contact with an address to its label; with one the
 * form has it chosen, with several it asks (D4). The help names the fields that are filled only when the mail goes.
 */
final class DealOfferType extends AbstractType
{
    public const string NAME = 'deal_offer';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $contacts = $options['contacts'];
        $builder
            ->add('contact', ChoiceType::class, [
                'label' => 'offer.form.contact',
                'choices' => array_keys($contacts),
                'choice_label' => static fn (string $id): string => $contacts[$id],
                'choice_translation_domain' => false,
                'placeholder' => 1 === \count($contacts) ? false : 'offer.form.contact_choose',
                'invalid_message' => 'crm.offer.contact',
                'constraints' => [new Assert\NotNull(message: 'crm.offer.contact')],
                'attr' => ['autofocus' => true],
            ])
            ->add('subject', TextType::class, [
                'label' => 'offer.form.subject',
                'constraints' => FieldRules::of(PropertyConstraints::emailSubject()),
                'attr' => ['data-counter-max' => PropertyConstraints::EMAIL_SUBJECT_MAX],
            ])
            ->add('body', MarkdownType::class, [
                'label' => 'offer.form.body',
                'constraints' => FieldRules::of(PropertyConstraints::activityBody()),
                'help' => 'offer.form.fields_help',
                'help_translation_parameters' => ['fields' => implode(', ', $options['filled_at_sending'])],
                'attr' => ['data-counter-max' => PropertyConstraints::NOTES_MAX, 'rows' => 14],
            ])
            ->add('expectedPackage', HiddenType::class)
            ->add('expectedAmount', HiddenType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DealOfferData::class, 'translation_domain' => 'crm']);
        $resolver->setRequired(['contacts', 'filled_at_sending']);
        $resolver->setAllowedTypes('contacts', 'string[]');
        $resolver->setAllowedTypes('filled_at_sending', 'string[]');
    }
}
