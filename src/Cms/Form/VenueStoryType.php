<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Venues\ValueObject\VideoLink;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The Fragen-und-Video card (#70). The video link is text, not `UrlType`: `VideoLink::fromInput()` reads the links
 * people copy and stores the canonical one; anything else is the field's `invalid_message`. The answers are named
 * children per locale with a row, `answers[<locale>]`. The view carries the venue's `package` for the notice.
 */
final class VenueStoryType extends VenueCardType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $builder->add('videoUrl', TextType::class, [
            'label' => 'story.field.video_url',
            'help' => 'story.help.video_url',
            'required' => false,
            'invalid_message' => 'cms.venue.video.host',
            'invalid_message_parameters' => ['{{ value }}' => ''],
            'attr' => ['inputmode' => 'url', 'spellcheck' => 'false', 'autocomplete' => 'off'],
        ]);
        $builder->get('videoUrl')->addModelTransformer(new CallbackTransformer(
            static fn (?string $url): string => $url ?? '',
            static function (?string $input): ?string {
                try {
                    return VideoLink::fromInput($input)?->url();
                } catch (\InvalidArgumentException $notAVideo) {
                    throw new TransformationFailedException('Not a YouTube or Vimeo video link.', 0, $notAVideo);
                }
            },
        ));

        $venue = $options['venue'];
        \assert($venue instanceof VenueEdit);
        $answers = $builder->create('answers', FormType::class, ['label' => false]);
        foreach (array_keys($venue->translations) as $locale) {
            $answers->add((string) $locale, VenueLocaleStoryType::class, ['label' => false]);
        }
        $builder->add($answers);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $venue = $options['venue'];
        \assert($venue instanceof VenueEdit);

        $view->vars['package'] = $venue->header->package;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefault('data_class', VenueStoryData::class);
    }
}
