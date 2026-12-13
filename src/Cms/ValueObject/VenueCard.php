<?php

declare(strict_types=1);

namespace App\Cms\ValueObject;

use App\Cms\Form\VenueAddressData;
use App\Cms\Form\VenueAddressType;
use App\Cms\Form\VenueBasicsData;
use App\Cms\Form\VenueBasicsType;
use App\Cms\Form\VenueBillingData;
use App\Cms\Form\VenueBillingType;
use App\Cms\Form\VenueCardData;
use App\Cms\Form\VenueCardType;
use App\Cms\Form\VenueContactData;
use App\Cms\Form\VenueContactType;
use App\Cms\Form\VenueFaqEntriesData;
use App\Cms\Form\VenueFaqEntriesType;
use App\Cms\Form\VenueGoogleData;
use App\Cms\Form\VenueGoogleType;
use App\Cms\Form\VenueOfferData;
use App\Cms\Form\VenueOfferType;
use App\Cms\Form\VenuePackageData;
use App\Cms\Form\VenuePackageType;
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

/**
 * The cards of the venue editor, in page order. Each has its own form, POST route and anchor (D24), so a
 * save returns to `…/{number}#<anchor>` and a failed one re-renders that card bound and the others fresh.
 */
enum VenueCard: string
{
    case Basics = 'basics';
    case Texts = 'texts';
    case Address = 'address';
    case Terms = 'terms';
    case Wedding = 'wedding';
    case Prices = 'prices';
    case WeddingPackages = 'wedding_packages';
    case Story = 'story';
    case Partners = 'partners';
    case Contact = 'contact';
    case Faq = 'faq';
    case Billing = 'billing';
    case Offer = 'offer';
    case Google = 'google';
    case Regions = 'regions';
    case Package = 'package';

    /**
     * The POST route, `admin_locations_<card>` (the navigation marks every `admin_locations_…` route).
     */
    public function route(): string
    {
        return 'admin_locations_'.$this->value;
    }

    /**
     * The page a stale card's reload link goes to.
     */
    public function editRoute(): string
    {
        return 'admin_locations_edit';
    }

    public function anchor(): string
    {
        return match ($this) {
            self::Basics => 'stammdaten',
            self::Texts => 'texte',
            self::Address => 'adresse',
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
            self::Google => 'google-bewertung',
            self::Regions => 'regionen',
            self::Package => 'paket',
        };
    }

    /**
     * The form's name, and so the prefix of its fields and its CSRF token id.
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
            self::Basics => VenueBasicsType::class,
            self::Texts => VenueTextsType::class,
            self::Address => VenueAddressType::class,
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
            self::Google => VenueGoogleType::class,
            self::Regions => VenueRegionsType::class,
            self::Package => VenuePackageType::class,
        };
    }

    /**
     * @return class-string<VenueCardData>
     */
    public function dataClass(): string
    {
        return match ($this) {
            self::Basics => VenueBasicsData::class,
            self::Texts => VenueTextsData::class,
            self::Address => VenueAddressData::class,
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
            self::Google => VenueGoogleData::class,
            self::Regions => VenueRegionsData::class,
            self::Package => VenuePackageData::class,
        };
    }
}
