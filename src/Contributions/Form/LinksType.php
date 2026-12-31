<?php

declare(strict_types=1);

namespace App\Contributions\Form;

use App\Contributions\Questionnaire\FieldType;
use App\Shared\Validator\CleanText;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Ten addresses, `0` to `9`. An address without a scheme gets https, because people paste `www.youtube.com/…`. The
 * attributes given to this field go to each input.
 */
final class LinksType extends AbstractType
{
    public const int COUNT = 10;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        for ($index = 0; $index < self::COUNT; ++$index) {
            $builder->add((string) $index, UrlType::class, [
                'required' => false,
                'label' => false,
                'default_protocol' => 'https',
                'attr' => [...$options['attr'], 'maxlength' => FieldType::Links->maxLength()],
                'constraints' => [
                    new Assert\Sequentially([
                        new CleanText(),
                        new Assert\Length(max: FieldType::Links->maxLength(), maxMessage: 'contributions.too_long'),
                    ]),
                    new Assert\Url(
                        message: 'contributions.questionnaire.link',
                        protocols: ['http', 'https'],
                        requireTld: true,
                        tldMessage: 'contributions.questionnaire.link',
                        groups: [QuestionnaireStepType::FORWARD],
                    ),
                ],
            ]);
        }
    }
}
