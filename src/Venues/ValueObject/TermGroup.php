<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The seventeen taxonomy groups. The first eight are the groups of the venue filters (DP-7,
 * FI-4), in filter order; the six added by #31 are owner facts (S14, DP-17) with no filter
 * yet (#33). `kind` and `style` come from #59 (S18), in the place of the old Gebäude-Art
 * group: the codes of `kind` are the values of VenueKind. `table_shape`, `rules` and
 * `service` are «Ausstattung» facts added by #79, without a filter.
 *
 * The value is stored in `taxonomy_terms.term_group` / `venue_terms.term_group`
 * (chk_taxonomy_terms_term_group); the Search\ReadModel\SearchCriteria codec maps the groups
 * it filters on to a query parameter (S4), so only those have one. The terms of each group
 * are rows of `taxonomy_terms`; labels come from the `venues` catalogue
 * (`term_group.<value>`, the term itself `term.<group>.<code>`).
 */
enum TermGroup: string implements TranslatableInterface
{
    case Setting = 'setting';
    case Kind = 'kind';
    case Style = 'style';
    case SuitableFor = 'suitable_for';
    case Infrastructure = 'infrastructure';
    case Furniture = 'furniture';
    case Technology = 'technology';
    case Surroundings = 'surroundings';
    case Ceremony = 'ceremony';
    case Amenity = 'amenity';
    case Dining = 'dining';
    case Vendor = 'vendor';
    case Usage = 'usage';
    case Language = 'language';
    case TableShape = 'table_shape';
    case Rules = 'rules';
    case Service = 'service';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('term_group.'.$this->value, [], 'venues', $locale);
    }
}
