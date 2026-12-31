<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

use App\Cms\Form\VenueAddressData;
use App\Cms\Form\VenueAddressType;
use App\Cms\Form\VenueBillingData;
use App\Cms\Form\VenueBillingType;
use App\Cms\Form\VenueCardData;
use App\Cms\Form\VenueCardType;
use App\Cms\Form\VenueContactData;
use App\Cms\Form\VenueContactType;
use App\Cms\Form\VenueFaqEntriesData;
use App\Cms\Form\VenueFaqEntriesType;
use App\Cms\Form\VenueOfferData;
use App\Cms\Form\VenueOfferType;
use App\Cms\Form\VenuePartnersData;
use App\Cms\Form\VenuePartnersType;
use App\Cms\Form\VenuePricesData;
use App\Cms\Form\VenuePricesType;
use App\Cms\Form\VenueRegionsData;
use App\Cms\Form\VenueRegionsType;
use App\Cms\Form\VenueStoryData;
use App\Cms\Form\VenueStoryType;
use App\Cms\Form\VenueTermsData;
use App\Cms\Form\VenueTermsType;
use App\Cms\Form\VenueTextsData;
use App\Cms\Form\VenueTextsType;
use App\Cms\Form\VenueWeddingData;
use App\Cms\Form\VenueWeddingPackagesData;
use App\Cms\Form\VenueWeddingPackagesType;
use App\Cms\Form\VenueWeddingType;
use App\Portal\Form\VenueCapacityData;
use App\Portal\Form\VenueCapacityType;
use App\Portal\Form\VenueTeamNoteData;
use App\Portal\Form\VenueTeamNoteType;

/**
 * The cards a manager edits, in page order (POR-8). `Cms\ValueObject\VenueCard` is the staff list: this one has
 * no `basics` and no `google` (#53: the Google place ID stays with staff), and every card is one part of the page's
 * single form (#86, `portal_location_save`). Thirteen cards reuse staff's form, data class and template (#70 added
 * prices, wedding packages, story and partners, #79 billing and offer, #86 regions with `staff: false`: the stated
 * regions only). Two are the manager's own: `Capacity`, the guest numbers, opens the page as «Grunddaten» (#86, R-43),
 * and `TeamNote`, the note to our team that staff only read (#96), closes it.
 */
enum LocationCard: string
{
    case Capacity = 'capacity';
    case Terms = 'terms';
    case Address = 'address';
    case Regions = 'regions';
    case Texts = 'texts';
    case Wedding = 'wedding';
    case Prices = 'prices';
    case WeddingPackages = 'wedding_packages';
    case Story = 'story';
    case Partners = 'partners';
    case Contact = 'contact';
    case Faq = 'faq';
    case Billing = 'billing';
    case Offer = 'offer';
    case TeamNote = 'team_note';

    /**
     * The page a stale card's reload link goes to.
     */
    public function editRoute(): string
    {
        return 'portal_location';
    }

    public function anchor(): string
    {
        return match ($this) {
            self::Texts => 'texte',
            self::Address => 'adresse',
            self::Regions => 'regionen',
            self::Terms => 'merkmale',
            self::Wedding => 'hochzeit',
            self::Prices => 'preise',
            self::WeddingPackages => 'hochzeitspakete',
            self::Story => 'fragen-video',
            self::Partners => 'partner',
            self::Contact => 'kontakt',
            self::Faq => 'haeufige-fragen',
            self::Billing => 'rechnung',
            self::Offer => 'angebot',
            self::Capacity => 'gaeste',
            self::TeamNote => 'hinweis',
        };
    }

    /**
     * The form's name, and so the prefix of its fields.
     */
    public function formName(): string
    {
        return 'venue_'.$this->value;
    }

    /**
     * @return class-string<VenueCardType>
     */
    public function formType(): string
    {
        return match ($this) {
            self::Texts => VenueTextsType::class,
            self::Address => VenueAddressType::class,
            self::Regions => VenueRegionsType::class,
            self::Terms => VenueTermsType::class,
            self::Wedding => VenueWeddingType::class,
            self::Prices => VenuePricesType::class,
            self::WeddingPackages => VenueWeddingPackagesType::class,
            self::Story => VenueStoryType::class,
            self::Partners => VenuePartnersType::class,
            self::Contact => VenueContactType::class,
            self::Faq => VenueFaqEntriesType::class,
            self::Billing => VenueBillingType::class,
            self::Offer => VenueOfferType::class,
            self::Capacity => VenueCapacityType::class,
            self::TeamNote => VenueTeamNoteType::class,
        };
    }

    /**
     * @return class-string<VenueCardData>
     */
    public function dataClass(): string
    {
        return match ($this) {
            self::Texts => VenueTextsData::class,
            self::Address => VenueAddressData::class,
            self::Regions => VenueRegionsData::class,
            self::Terms => VenueTermsData::class,
            self::Wedding => VenueWeddingData::class,
            self::Prices => VenuePricesData::class,
            self::WeddingPackages => VenueWeddingPackagesData::class,
            self::Story => VenueStoryData::class,
            self::Partners => VenuePartnersData::class,
            self::Contact => VenueContactData::class,
            self::Faq => VenueFaqEntriesData::class,
            self::Billing => VenueBillingData::class,
            self::Offer => VenueOfferData::class,
            self::Capacity => VenueCapacityData::class,
            self::TeamNote => VenueTeamNoteData::class,
        };
    }

    public function template(): string
    {
        return match ($this) {
            self::Capacity, self::TeamNote => 'portal/location/_card_'.$this->value.'.html.twig',
            default => 'admin/cms/venue/_card_'.$this->value.'.html.twig',
        };
    }
}
