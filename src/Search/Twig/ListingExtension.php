<?php

declare(strict_types=1);

namespace App\Search\Twig;

use App\Geo\ReadModel\PlaceResolver;
use App\Geo\ReadModel\ResolvedPlace;
use App\Media\ValueObject\ImageVariants;
use App\Media\ValueObject\Picture;
use App\Search\ReadModel\CardPhoto;
use App\Search\ReadModel\FilterDataQuery;
use App\Search\ReadModel\RegionNameQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Venues\ValueObject\TermGroup;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * Listing helpers for templates, which cannot build URLs from a SearchCriteria or construct
 * a Picture themselves:
 *
 * - `listing_path(criteria, page?)`: the canonical listing URL of a filter state (#6 toQuery()),
 *   always on `/locations` (#66: a filter state never moves onto a landing page's path).
 * - `listing_path_without(criteria, params, value?)`: the same without whole params, or
 *   without one value of a list param (a chip's remove link). Always drops `page`.
 * - `listing_form(criteria, params)`: an overlay GET form's `action` (the listing), the `except`
 *   list for `_hidden_state` (its own params) and its live `count` URL, which ends in `?`
 *   (live-count.js appends the form data).
 * - `card_picture(photo, venueName)`: the CardPhoto → Picture recipe of #6, null without variants.
 * - `venue_path(slug)`: the detail page's path (#8's `venue_show`).
 * - `selected_place(criteria)`: the filter's `place` resolved to its town, null without a place or for an unknown one.
 * - `filter_has_data(filter)`: whether a published venue carries the filter's data (FilterDataQuery).
 * - `filter_terms(group, criteria)`: the group's codes with data or active, in vocabulary order.
 * - `region_name(slug)`: a region's name, null for an unknown slug (#78).
 * - `region_names(slugs)`: slug → name for the `region` chips in one query, without unknown slugs (#20).
 */
final class ListingExtension
{
    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        private readonly TranslatorInterface $translator,
        private readonly PlaceResolver $places,
        private readonly FilterDataQuery $filterData,
        private readonly RegionNameQuery $regionNames,
    ) {
    }

    #[AsTwigFunction('listing_path')]
    public function listingPath(SearchCriteria $criteria, ?int $page = null): string
    {
        return $this->urls->generate('listing', (null === $page ? $criteria : $criteria->withPage($page))->toQuery());
    }

    /**
     * @param string|list<string> $params
     */
    #[AsTwigFunction('listing_path_without')]
    public function listingPathWithout(SearchCriteria $criteria, string|array $params, ?string $value = null): string
    {
        $query = $criteria->toQuery();
        unset($query['page']);

        foreach ((array) $params as $param) {
            if (!isset($query[$param])) {
                continue;
            }
            if (null === $value) {
                unset($query[$param]);
                continue;
            }
            $current = $query[$param];
            if (\is_array($current)) {
                $rest = array_values(array_filter($current, static fn (string $item): bool => $item !== $value));
                if ([] === $rest) {
                    unset($query[$param]);
                } else {
                    // One region is a string, as in SearchCriteria::toQuery().
                    $query[$param] = 'region' === $param && 1 === \count($rest) ? $rest[0] : $rest;
                }
            } elseif ($current === $value) {
                unset($query[$param]);
            }
        }

        return $this->urls->generate('listing', $query);
    }

    /**
     * @param list<string> $params the form's own parameters
     *
     * @return array{action: string, except: list<string>, count: string}
     */
    #[AsTwigFunction('listing_form')]
    public function listingForm(SearchCriteria $criteria, array $params): array
    {
        $count = $this->urls->generate('_search_count');

        return [
            'action' => $this->urls->generate('listing'),
            'except' => array_values(array_unique($params)),
            'count' => $count.(str_contains($count, '?') ? '&' : '?'),
        ];
    }

    #[AsTwigFunction('card_picture')]
    public function cardPicture(CardPhoto $photo, string $venueName): ?Picture
    {
        if (!$photo->hasVariants()) {
            return null;
        }
        \assert(null !== $photo->width && null !== $photo->height && null !== $photo->dominantColor && null !== $photo->variants);

        return new Picture(
            $photo->venueNumber,
            $photo->photoId,
            $photo->width,
            $photo->height,
            $photo->dominantColor,
            ImageVariants::fromArray($photo->variants),
            $photo->alt ?? $this->translator->trans('picture.alt_fallback', ['name' => $venueName, 'position' => $photo->position], 'media'),
        );
    }

    #[AsTwigFunction('venue_path')]
    public function venuePath(string $slug): string
    {
        return $this->urls->generate('venue_show', ['slug' => $slug]);
    }

    #[AsTwigFunction('selected_place')]
    public function selectedPlace(SearchCriteria $criteria): ?ResolvedPlace
    {
        return null === $criteria->place ? null : $this->places->resolve($criteria->place);
    }

    #[AsTwigFunction('filter_has_data')]
    public function filterHasData(string $filter): bool
    {
        return $this->filterData->has($filter);
    }

    /**
     * @return list<string>
     */
    #[AsTwigFunction('filter_terms')]
    public function filterTerms(TermGroup $group, SearchCriteria $criteria): array
    {
        return $this->filterData->terms($group, $criteria->termCodes($group));
    }

    #[AsTwigFunction('region_name')]
    public function regionName(string $slug): ?string
    {
        return $this->regionNames->name($slug);
    }

    /**
     * @param list<string> $slugs
     *
     * @return array<string, string>
     */
    #[AsTwigFunction('region_names')]
    public function regionNames(array $slugs): array
    {
        return $this->regionNames->names($slugs);
    }
}
