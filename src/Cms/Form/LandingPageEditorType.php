<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Admin\Form\MarkdownType;
use App\Cms\ValueObject\VerbatimText;
use App\Shared\ValueObject\LandingPageFacts;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The landing editor (#76), named apart from `Shared\ValueObject\LandingPageType`. Children:
 * slug, name, mainKeyword, indexable, title, metaDescription, h1, intro, `sectionRows[1..3]`
 * (heading, body), `faqRows[1..n]` (question, answer; n from the data) and the hidden
 * `loadedAt`. Option `facts`: the page's fallbacks, shown as the placeholders of title,
 * description and h1; title and description carry the hooks of `serp-preview.js`.
 */
final class LandingPageEditorType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $facts = $options['facts'];
        \assert(null === $facts || $facts instanceof LandingPageFacts);
        $placeholder = static fn (?string $text): array => null === $text || '' === $text ? [] : ['placeholder' => new VerbatimText($text)];

        $builder
            ->add('slug', TextType::class, [
                'label' => 'landing.editor.field.slug',
                'help' => 'landing.editor.help.slug',
                'attr' => ['spellcheck' => 'false', 'autocomplete' => 'off', 'data-counter-max' => LandingPageData::MAX_SLUG_LENGTH],
            ])
            ->add('name', TextType::class, [
                'label' => 'landing.editor.field.name',
                'help' => 'landing.editor.help.name',
                'attr' => ['data-counter-max' => LandingPageData::MAX_LINE_LENGTH],
            ])
            ->add('mainKeyword', TextType::class, [
                'label' => 'landing.editor.field.main_keyword',
                'help' => 'landing.editor.help.main_keyword',
                'required' => false,
                'attr' => ['data-counter-max' => LandingPageData::MAX_LINE_LENGTH],
            ])
            ->add('indexable', CheckboxType::class, [
                'label' => 'landing.editor.field.indexable',
                'help' => 'landing.editor.help.indexable',
                'required' => false,
            ])
            ->add('title', TextType::class, [
                'label' => 'landing.editor.field.title',
                'help' => 'landing.editor.help.title',
                'required' => false,
                'attr' => ['data-counter-max' => LandingPageData::MAX_LINE_LENGTH, 'data-serp-source' => 'title'] + $placeholder($facts?->defaultTitle),
            ])
            ->add('metaDescription', TextareaType::class, [
                'label' => 'landing.editor.field.meta_description',
                'help' => 'landing.editor.help.meta_description',
                'required' => false,
                'attr' => ['rows' => 3, 'data-counter-max' => LandingPageData::MAX_META_DESCRIPTION_LENGTH, 'data-serp-source' => 'description'] + $placeholder($facts?->defaultDescription),
            ])
            ->add('h1', TextType::class, [
                'label' => 'landing.editor.field.h1',
                'help' => 'landing.editor.help.h1',
                'required' => false,
                'attr' => ['data-counter-max' => LandingPageData::MAX_LINE_LENGTH] + $placeholder($facts?->defaultH1),
            ])
            ->add('intro', MarkdownType::class, [
                'label' => 'landing.editor.field.intro',
                'help' => 'landing.editor.help.intro',
                'required' => false,
                'attr' => ['rows' => 6, 'data-counter-max' => LandingPageData::MAX_TEXT_LENGTH],
            ])
            ->add('loadedAt', HiddenType::class);

        $data = $builder->getData();
        $faqRows = $data instanceof LandingPageData ? \count($data->faqRows) : LandingPageData::EMPTY_FAQ_ROWS;

        $sections = $builder->create('sectionRows', FormType::class, ['label' => false]);
        for ($i = 1; $i <= LandingPageData::SECTION_ROWS; ++$i) {
            $sections->add((string) $i, LandingPageSectionType::class, ['number' => $i]);
        }
        $faq = $builder->create('faqRows', FormType::class, ['label' => false]);
        for ($i = 1; $i <= $faqRows; ++$i) {
            $faq->add((string) $i, LandingPageFaqType::class, ['number' => $i]);
        }
        $builder->add($sections)->add($faq);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => LandingPageData::class,
            'translation_domain' => 'cms',
            'facts' => null,
        ]);
        $resolver->setAllowedTypes('facts', ['null', LandingPageFacts::class]);
    }
}
