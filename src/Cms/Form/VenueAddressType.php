<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Admin\Form\ComboboxType;
use App\Cms\ReadModel\VenueEdit;
use App\Geo\ValueObject\Canton;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Form\SubmitButton;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * The address card. `useTownCentre` is a submit button; a listener copies its press into the data before
 * validation, so the rules and `toCommand()` see it. The template must put a nameless default submit first
 * (P4), or Enter in any field would press it.
 *
 * `staff` (#85, R-45, R-47): staff's card, the default, has the canton select and lat/lng as numbers. A
 * manager's (`staff: false`, `/konto`) has no canton (it follows the town), lat/lng as hidden fields that
 * the pin map writes and that round-trip without JS (S3), and a required town. A crafted `canton` is then
 * an extra field, a 422.
 */
final class VenueAddressType extends VenueCardType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);
        $staff = $options['staff'];

        $builder->add('town', ComboboxType::class, [
            'label' => 'address.field.town',
            'help' => 'address.help.town',
            'required' => !$staff,
            'url' => $options['town_lookup_url'],
            'free_text' => true,
            'attr' => ['autocomplete' => 'off'],
            'constraints' => $staff ? [] : [new NotBlank(message: 'cms.venue.town.required')],
        ]);
        if ($staff) {
            $builder->add('canton', EnumType::class, [
                'class' => Canton::class,
                'label' => 'address.field.canton',
                'required' => false,
                'placeholder' => 'address.placeholder.canton',
            ]);
        }
        $builder->add('street', TextType::class, ['label' => 'address.field.street', 'required' => false]);
        if ($staff) {
            $builder
                ->add('lat', DecimalTextType::class, ['label' => 'address.field.lat', 'required' => false])
                ->add('lng', DecimalTextType::class, ['label' => 'address.field.lng', 'required' => false]);
        } else {
            $builder
                ->add('lat', HiddenType::class)
                ->add('lng', HiddenType::class);
        }
        $builder->add('useTownCentre', SubmitType::class, ['label' => 'address.action.town_centre']);

        foreach (['station', 'highway', 'airport'] as $kind) {
            $builder
                ->add($kind.'Km', DecimalTextType::class, ['label' => 'address.field.'.$kind.'_km', 'required' => false])
                ->add($kind.'Name', TextType::class, ['label' => 'address.field.'.$kind.'_name', 'required' => false]);
        }

        if (VenueAddressData::showsRegions($options['venue'])) {
            $regions = $builder->create('regions', FormType::class, ['label' => false]);
            foreach (array_keys($options['venue']->translations) as $locale) {
                $regions->add((string) $locale, TextType::class, [
                    'label' => 'address.field.region',
                    'help' => 'address.help.region',
                    'required' => false,
                    'constraints' => [new Length(max: 60, maxMessage: 'cms.venue.too_long')],
                    'attr' => ['data-counter-max' => 60],
                ]);
            }
            $builder->add($regions);
        }

        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $data = $event->getData();
            $button = $event->getForm()->get('useTownCentre');
            if ($data instanceof VenueAddressData && $button instanceof SubmitButton) {
                $data->useTownCentre = $button->isClicked();
            }
        }, 1);
    }

    /**
     * `staff`, `coordinates_from_town` and `distance_manual` (kind → set by hand) for the card's template.
     */
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        parent::buildView($view, $form, $options);
        $venue = $options['venue'];
        \assert($venue instanceof VenueEdit);

        $view->vars['staff'] = $options['staff'];
        $view->vars['coordinates_from_town'] = $venue->coordinatesFromTown;
        $view->vars['distance_manual'] = [
            'station' => $venue->stationManual,
            'highway' => $venue->highwayManual,
            'airport' => $venue->airportManual,
        ];
    }

    /**
     * `pin` feeds the pin map's props (#85, R-45): the ids of the lat and lng inputs it writes and the point
     * they hold now, both null unless both are numbers inside the editor's box (a 422 re-render may hold text).
     */
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $lat = self::coordinate($view->children['lat']->vars['value'] ?? null, VenueAddressData::LAT_MIN, VenueAddressData::LAT_MAX);
        $lng = self::coordinate($view->children['lng']->vars['value'] ?? null, VenueAddressData::LNG_MIN, VenueAddressData::LNG_MAX);
        $known = null !== $lat && null !== $lng;

        $view->vars['pin'] = [
            'latInputId' => $view->children['lat']->vars['id'],
            'lngInputId' => $view->children['lng']->vars['id'],
            'lat' => $known ? $lat : null,
            'lng' => $known ? $lng : null,
            'fromTown' => $view->vars['coordinates_from_town'],
        ];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefaults([
            'data_class' => VenueAddressData::class,
            'town_lookup_url' => null,
            'staff' => true,
        ]);
        $resolver->setAllowedTypes('town_lookup_url', ['null', 'string']);
        $resolver->setAllowedTypes('staff', 'bool');
    }

    private static function coordinate(mixed $value, float $min, float $max): ?float
    {
        if (!\is_string($value) || 1 !== preg_match(VenueAddressData::DECIMAL, $value)) {
            return null;
        }
        $number = (float) $value;

        return $number >= $min && $number <= $max ? $number : null;
    }
}
