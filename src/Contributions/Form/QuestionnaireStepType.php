<?php

declare(strict_types=1);

namespace App\Contributions\Form;

use App\Cms\Form\AuthorType;
use App\Cms\Form\SafeClientName;
use App\Cms\VenuePhotoUpload;
use App\Contributions\FileStore;
use App\Contributions\Questionnaire\Field;
use App\Contributions\Questionnaire\FieldType;
use App\Contributions\Questionnaire\Step;
use App\Contributions\ValueObject\Profession;
use App\Contributions\ValueObject\WritingMode;
use App\Shared\Validator\CleanText;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * One step of a questionnaire, a child per field code (#98). Two validation groups: `Default` is what every save must
 * meet, `forward` what «Weiter» asks for on top. «Zurück», `upload` and `remove` run only the first, so that
 * half an answer is kept. The rules of the files are in the first.
 * The templates get the form alone, so a child carries its label, its help and `aria-required`.
 */
final class QuestionnaireStepType extends AbstractType
{
    public const string FORWARD = 'forward';

    /** The id of the `<datalist>` that `_fields.html.twig` prints. */
    public const string VENUE_LIST = 'questionnaire_venues';

    /** gd reads these, so the author photo can become the picture beside the name. */
    private const array AUTHOR_PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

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

        $fileField = $step->fileField();
        if (null !== $fileField) {
            $builder
                ->add('upload', SubmitType::class, ['validation_groups' => [Constraint::DEFAULT_GROUP]])
                ->add('remove', SubmitType::class, ['validation_groups' => [Constraint::DEFAULT_GROUP]])
                ->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event) use ($fileField): void {
                    $data = $event->getData();
                    if (\is_array($data) && isset($data[$fileField->code])) {
                        $data[$fileField->code] = self::withSafeNames($data[$fileField->code]);
                        $event->setData($data);
                    }
                });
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
                'post_max_size_message' => 'contributions.file.request_too_large',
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
            FieldType::Profession => $builder->add($field->code, ChoiceType::class, $options + self::tiles(array_column(Profession::cases(), 'value'), 'profession.')),
            FieldType::WritingMode => $builder->add($field->code, ChoiceType::class, $options + self::tiles(array_column(WritingMode::cases(), 'value'), 'writing_mode.')),
            FieldType::Links => $builder->add($field->code, LinksType::class, $options),
            FieldType::Photos => $builder->add($field->code, FileType::class, [
                'multiple' => true,
                'attr' => ['accept' => 'image/*'],
                'constraints' => [new Assert\All([self::photoRule()])],
            ] + $options),
            FieldType::AuthorPhoto => $builder->add($field->code, FileType::class, [
                'attr' => ['accept' => implode(',', self::AUTHOR_PHOTO_TYPES)],
                'constraints' => [new Assert\Sequentially([self::authorPhotoRule(), self::pngPixelRule()])],
            ] + $options),
        };
    }

    /**
     * @param list<string> $values
     * @param string       $prefix of the label's key, before the value
     *
     * @return array<string, mixed>
     */
    private static function tiles(array $values, string $prefix): array
    {
        return [
            'expanded' => true,
            'placeholder' => false,
            'choices' => $values,
            'choice_label' => static fn (string $value): TranslatableMessage => new TranslatableMessage($prefix.$value, [], 'contributions'),
        ];
    }

    private static function withSafeNames(mixed $file): mixed
    {
        return match (true) {
            $file instanceof UploadedFile => SafeClientName::of($file),
            \is_array($file) => array_map(self::withSafeNames(...), $file),
            default => $file,
        };
    }

    /**
     * The person may send several photos, so a message names the file wherever the validator knows its name.
     */
    private static function photoRule(): Assert\File
    {
        return new Assert\File(
            maxSize: VenuePhotoUpload::MAX_SIZE,
            mimeTypes: array_keys(FileStore::EXTENSIONS),
            notFoundMessage: 'contributions.file.failed',
            notReadableMessage: 'contributions.file.failed',
            maxSizeMessage: 'contributions.file.too_large',
            mimeTypesMessage: 'contributions.file.photo_type',
            disallowEmptyMessage: 'contributions.file.empty',
            uploadIniSizeErrorMessage: 'contributions.file.refused_size',
            uploadFormSizeErrorMessage: 'contributions.file.refused_size',
            uploadPartialErrorMessage: 'contributions.file.failed',
            uploadNoTmpDirErrorMessage: 'contributions.file.failed',
            uploadCantWriteErrorMessage: 'contributions.file.failed',
            uploadExtensionErrorMessage: 'contributions.file.failed',
            uploadErrorMessage: 'contributions.file.failed',
        );
    }

    private static function authorPhotoRule(): Assert\Image
    {
        return new Assert\Image(
            maxSize: VenuePhotoUpload::MAX_SIZE,
            mimeTypes: self::AUTHOR_PHOTO_TYPES,
            minWidth: AuthorType::MIN_WIDTH,
            maxPixels: FileStore::MAX_PREVIEW_PIXELS,
            notFoundMessage: 'contributions.file.failed',
            notReadableMessage: 'contributions.file.failed',
            maxSizeMessage: 'contributions.file.too_large',
            mimeTypesMessage: 'contributions.file.author_type',
            disallowEmptyMessage: 'contributions.file.empty',
            uploadIniSizeErrorMessage: 'contributions.file.refused_size',
            uploadFormSizeErrorMessage: 'contributions.file.refused_size',
            uploadPartialErrorMessage: 'contributions.file.failed',
            uploadNoTmpDirErrorMessage: 'contributions.file.failed',
            uploadCantWriteErrorMessage: 'contributions.file.failed',
            uploadExtensionErrorMessage: 'contributions.file.failed',
            uploadErrorMessage: 'contributions.file.failed',
            sizeNotDetectedMessage: 'contributions.file.failed',
            minWidthMessage: 'contributions.file.too_small',
            maxPixelsMessage: 'contributions.file.too_many_pixels',
        );
    }

    /**
     * The `Image` rule knows one pixel limit for all types.
     */
    private static function pngPixelRule(): Assert\Callback
    {
        return new Assert\Callback(static function (mixed $file, ExecutionContextInterface $context): void {
            $size = $file instanceof UploadedFile ? @getimagesize($file->getPathname()) : false;
            if (false !== $size && \IMAGETYPE_PNG === $size[2] && FileStore::hasTooManyPixels($size[0], $size[1], 'image/png')) {
                $context->addViolation('contributions.file.png_too_many_pixels');
            }
        });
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
