<?php

declare(strict_types=1);

namespace App\Cms\Form;

use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The Angebot card (#79): `offerFrom` and `offerUntil` are single `YYYY-MM-DD` date fields read and written as
 * `Y-m-d` strings; the texts are named children per locale with a row, `offerTexts[<locale>]`, as the
 * Hochzeit card's texts.
 */
final class VenueOfferType extends VenueCardType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        foreach (['offerFrom' => 'offer.field.from', 'offerUntil' => 'offer.field.until'] as $name => $label) {
            $builder->add($name, DateType::class, [
                'label' => $label,
                'required' => false,
                'widget' => 'single_text',
                'input' => 'string',
                'input_format' => 'Y-m-d',
                'invalid_message' => 'cms.venue.offer.date_format',
                'invalid_message_parameters' => ['{{ value }}' => ''],
            ]);
            // As the curfew time: with `input: string` an empty field may come back as '', which is no `Y-m-d`.
            $builder->get($name)->addModelTransformer(new CallbackTransformer(
                static fn (?string $day): ?string => $day,
                static fn (?string $day): ?string => '' === $day ? null : $day,
            ));
        }

        $texts = $builder->create('offerTexts', FormType::class, ['label' => false]);
        foreach (array_keys($options['venue']->translations) as $locale) {
            $texts->add((string) $locale, TextType::class, [
                'label' => 'offer.field.text',
                'help' => 'offer.help.text',
                'required' => false,
                'attr' => ['data-counter-max' => 160],
            ]);
        }
        $builder->add($texts);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefault('data_class', VenueOfferData::class);
    }
}
