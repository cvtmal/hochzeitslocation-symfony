<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Geo\ReadModel\RegionList;
use App\Portal\CommandHandler\SubmitPartnerHandler;
use App\Portal\ValueObject\PartnerCategory;
use App\Venues\ValueObject\VenueKind;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The partner form on /backlink (#84, R-50, S22). Labels are in the page's template. `website` is the honeypot,
 * as on the price page (#67); the partner's website is `site`. The form sits in a page that is cached for every
 * visitor, so nothing here differs per visitor.
 *
 * - `logo`: JPEG, PNG or WebP only (never SVG), up to 5 MB and `MEDIA_MAX_PIXELS`, at least 360 px wide: the
 *   generator never upscales, so a narrower logo would have no 360 variant.
 * - `site`: a text field, not `UrlType`, whose `type="url"` makes the browser refuse `example.ch`; trimmed, and
 *   `https://` prepended when the value names no scheme, before validation.
 * - `category`: one select, the location kinds and the services in two groups (`location:<kind>`, `service:<category>`).
 * - `region`: the whole of Switzerland first, then the hubs by name; the option values are the hub slugs, the data
 *   the hub's id.
 */
final class PartnerSubmissionType extends AbstractType
{
    public const string MAX_SIZE = '5M';
    public const int MIN_WIDTH = 360;

    public function __construct(
        private readonly RegionList $regions,
        private readonly TranslatorInterface $translator,
        #[Autowire('%app.media_max_pixels%')]
        private readonly int $maxPixels,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('logo', FileType::class, [
                'required' => true,
                'constraints' => [$this->logoRule()],
                'attr' => ['accept' => implode(',', array_keys(SubmitPartnerHandler::EXTENSIONS))],
            ])
            ->add('name', TextType::class, ['attr' => ['autocomplete' => 'organization']])
            ->add('site', TextType::class, [
                'attr' => ['autocomplete' => 'url', 'inputmode' => 'url'],
            ])
            ->add('email', EmailType::class, ['attr' => ['autocomplete' => 'email']])
            ->add('category', ChoiceType::class, [
                'placeholder' => 'backlink.form.category.placeholder',
                'choices' => self::categoryChoices(),
                'choice_label' => self::categoryLabel(...),
                'invalid_message' => 'partner_submission.category.required',
            ])
            ->add('region', ChoiceType::class, $this->regionOptions())
            ->add('website', TextType::class, [
                'mapped' => false,
                'required' => false,
                'attr' => ['autocomplete' => 'off', 'tabindex' => -1],
            ]);

        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $data = $event->getData();
            if (\is_array($data) && \is_string($data['site'] ?? null)) {
                $data['site'] = self::normaliseSite($data['site']);
                $event->setData($data);
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PartnerSubmissionData::class,
            'translation_domain' => 'portal',
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'partner_submission';
    }

    /**
     * Trims the website and prepends `https://` when it names no scheme, so `example.ch` passes as
     * `https://example.ch`. An empty value stays empty for `NotBlank`.
     */
    public static function normaliseSite(string $site): string
    {
        $site = trim($site);
        if ('' === $site || 1 === preg_match('#^[a-z][a-z0-9+.\-]*://#i', $site)) {
            return $site;
        }

        return 'https://'.ltrim($site, '/');
    }

    /**
     * Every message is a `validators` key without the file's name or size.
     */
    private function logoRule(): Assert\Image
    {
        return new Assert\Image(
            maxSize: self::MAX_SIZE,
            mimeTypes: array_keys(SubmitPartnerHandler::EXTENSIONS),
            minWidth: self::MIN_WIDTH,
            maxPixels: $this->maxPixels,
            notFoundMessage: 'partner_submission.logo.failed',
            notReadableMessage: 'partner_submission.logo.failed',
            maxSizeMessage: 'partner_submission.logo.too_large',
            mimeTypesMessage: 'partner_submission.logo.type',
            disallowEmptyMessage: 'partner_submission.logo.empty',
            uploadIniSizeErrorMessage: 'partner_submission.logo.too_large',
            uploadFormSizeErrorMessage: 'partner_submission.logo.too_large',
            uploadPartialErrorMessage: 'partner_submission.logo.failed',
            uploadNoFileErrorMessage: 'partner_submission.logo.required',
            uploadNoTmpDirErrorMessage: 'partner_submission.logo.failed',
            uploadCantWriteErrorMessage: 'partner_submission.logo.failed',
            uploadExtensionErrorMessage: 'partner_submission.logo.failed',
            uploadErrorMessage: 'partner_submission.logo.failed',
            sizeNotDetectedMessage: 'partner_submission.logo.unreadable',
            minWidthMessage: 'partner_submission.logo.too_narrow',
            maxPixelsMessage: 'partner_submission.logo.too_many_pixels',
        );
    }

    /**
     * @return array<string, array<string, string>> group label key → value → value
     */
    private static function categoryChoices(): array
    {
        $locations = [];
        foreach (VenueKind::cases() as $kind) {
            $value = PartnerSubmissionData::LOCATION_PREFIX.$kind->value;
            $locations[$value] = $value;
        }
        $services = [];
        foreach (PartnerCategory::services() as $category) {
            $value = PartnerSubmissionData::SERVICE_PREFIX.$category->value;
            $services[$value] = $value;
        }

        return [
            'backlink.form.category.group_location' => $locations,
            'backlink.form.category.group_service' => $services,
        ];
    }

    private static function categoryLabel(string $value): TranslatableInterface
    {
        if (str_starts_with($value, PartnerSubmissionData::LOCATION_PREFIX)) {
            return VenueKind::from(substr($value, \strlen(PartnerSubmissionData::LOCATION_PREFIX)));
        }

        return PartnerCategory::from(substr($value, \strlen(PartnerSubmissionData::SERVICE_PREFIX)));
    }

    /**
     * The hub names are proper nouns from `regions`, so the labels are not translated again
     * (`choice_translation_domain` false); the whole country's label is translated here.
     *
     * @return array<string, mixed>
     */
    private function regionOptions(): array
    {
        $labels = [PartnerSubmissionData::WHOLE_COUNTRY => $this->translator->trans('backlink.form.region.whole_country', [], 'portal')];
        $slugs = [PartnerSubmissionData::WHOLE_COUNTRY => PartnerSubmissionData::WHOLE_COUNTRY];
        foreach ($this->regions->hubs() as $hub) {
            $labels[$hub->id] = $hub->name;
            $slugs[$hub->id] = $hub->slug;
        }

        return [
            'placeholder' => 'backlink.form.region.placeholder',
            'choices' => array_combine(array_keys($labels), array_keys($labels)),
            'choice_label' => static fn (string $id): string => $labels[$id] ?? $id,
            'choice_value' => static fn (?string $id): ?string => null === $id ? null : ($slugs[$id] ?? $id),
            'choice_translation_domain' => false,
            'invalid_message' => 'partner_submission.region.required',
        ];
    }
}
