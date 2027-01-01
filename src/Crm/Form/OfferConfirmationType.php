<?php

declare(strict_types=1);

namespace App\Crm\Form;

use App\Crm\OfferConfirmationFields;
use App\Crm\ValueObject\ConfirmationField;
use App\Shared\Validator\CleanText;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What a venue may fill in when it confirms its offer (S38), nothing of it required. Its data is an array by
 * `ConfirmationField::key()`, null where a field stayed empty.
 */
final class OfferConfirmationType extends AbstractType
{
    public function __construct(
        private readonly OfferConfirmationFields $fields,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach ($this->fields->all() as $field) {
            $builder->add($field->key(), match ($field->inputType()) {
                'text' => TextType::class,
                'email' => EmailType::class,
                'textarea' => TextareaType::class,
            }, [
                'required' => false,
                'label' => $field->labelKey(),
                'attr' => ['maxlength' => $field->maxLength()],
                'constraints' => [self::rules($field)],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'crm']);
    }

    public function getBlockPrefix(): string
    {
        return 'offer_confirmation';
    }

    /**
     * `CleanText` first and alone: the other messages would quote the value, and the ICU formatter throws on invalid UTF-8.
     */
    private static function rules(ConfirmationField $field): Assert\Sequentially
    {
        $rules = [new CleanText(), new Assert\Length(max: $field->maxLength(), maxMessage: 'crm.property.too_long')];
        if ('email' === $field->inputType()) {
            $rules[] = new Assert\Email(message: 'crm.property.email', mode: Assert\Email::VALIDATION_MODE_STRICT);
        }

        return new Assert\Sequentially($rules);
    }
}
