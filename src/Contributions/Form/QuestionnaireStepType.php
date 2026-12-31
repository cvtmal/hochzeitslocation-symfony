<?php

declare(strict_types=1);

namespace App\Contributions\Form;

use App\Contributions\Questionnaire\Field;
use App\Contributions\Questionnaire\FieldType;
use App\Contributions\Questionnaire\Step;
use App\Contributions\ValueObject\Profession;
use App\Shared\Validator\CleanText;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * One step of a questionnaire, a child per field code (#98). Two validation groups: `Default` is what every save must
 * meet, `forward` what «Weiter» asks for on top. «Zurück» runs only the first, so that half an answer is kept.
 * The templates get the form alone, so a child carries its label, its help and `aria-required`.
 */
final class QuestionnaireStepType extends AbstractType
{
    public const string FORWARD = 'forward';

    /** The id of the `<datalist>` that `_fields.html.twig` prints. */
    public const string VENUE_LIST = 'questionnaire_venues';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $step = $options['step'];
        \assert($step instanceof Step);

        foreach ($step->shown($options['answers']) as $field) {
            $this->addField($builder, $field);
        }

        if ($options['with_back']) {
            $builder->add('back', SubmitType::class, ['validation_groups' => [Constraint::DEFAULT_GROUP]]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setRequired(['step', 'answers', 'with_back'])
            ->setAllowedTypes('step', Step::class)
            ->setAllowedTypes('answers', 'array')
            ->setAllowedTypes('with_back', 'bool')
            ->setDefaults([
                'translation_domain' => 'contributions',
                'validation_groups' => new Assert\GroupSequence([Constraint::DEFAULT_GROUP, self::FORWARD]),
                'constraints' => static fn (Options $options): array => [
                    self::required($options['step'], $options['answers']),
                ],
            ]);
    }

    public function getBlockPrefix(): string
    {
        return 'questionnaire';
    }

    /**
     * @param array<string, mixed> $answers the stored ones; what was just sent goes on top
     */
    private static function required(Step $step, array $answers): Assert\Callback
    {
        return new Assert\Callback(static function (mixed $data, ExecutionContextInterface $context) use ($step, $answers): void {
            foreach ($step->missing([...$answers, ...(\is_array($data) ? $data : [])]) as $field) {
                $context->buildViolation((string) $field->required)->atPath("[{$field->code}]")->addViolation();
            }
        }, groups: [self::FORWARD]);
    }

    private function addField(FormBuilderInterface $builder, Field $field): void
    {
        $attributes = array_filter([
            'placeholder' => $field->placeholder,
            'autocomplete' => $field->autocomplete,
            'maxlength' => $field->type->maxLength(),
            'list' => FieldType::Venue === $field->type ? self::VENUE_LIST : null,
            'aria-required' => null === $field->required ? null : 'true',
        ], static fn (string|int|null $value): bool => null !== $value);

        $options = ['required' => false, 'label' => $field->label, 'help' => $field->help, 'attr' => $attributes];

        match ($field->type) {
            FieldType::Text, FieldType::Venue => $builder->add($field->code, TextType::class, $options + self::text($field)),
            FieldType::Textarea => $builder->add($field->code, TextareaType::class, $options + self::text($field)),
            FieldType::Email => $builder->add($field->code, EmailType::class, $options + self::text($field, new Assert\Email(
                message: 'contributions.questionnaire.email',
                mode: Assert\Email::VALIDATION_MODE_STRICT,
                groups: [self::FORWARD],
            ))),
            FieldType::Checkbox => $builder->add($field->code, CheckboxType::class, $options),
            FieldType::Profession => $builder->add($field->code, ChoiceType::class, $options + [
                'expanded' => true,
                'placeholder' => false,
                'choices' => array_column(Profession::cases(), 'value'),
                'choice_label' => static fn (string $profession): TranslatableMessage => new TranslatableMessage('profession.'.$profession, [], 'contributions'),
            ]),
            FieldType::Links => $builder->add($field->code, LinksType::class, $options),
        };
    }

    /**
     * @return array{empty_data: string, constraints: list<Constraint>}
     */
    private static function text(Field $field, Constraint ...$more): array
    {
        return [
            'empty_data' => '',
            'constraints' => [
                new Assert\Sequentially([
                    new CleanText(),
                    new Assert\Length(max: $field->type->maxLength(), maxMessage: 'contributions.too_long'),
                ]),
                ...array_values($more),
            ],
        ];
    }
}
