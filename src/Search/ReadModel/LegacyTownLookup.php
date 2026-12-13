<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use Doctrine\DBAL\Connection;

/**
 * The town behind a v1 town page (`…/{canton}/{town}`, #17), by the slugs it was reached under
 * (`cantons.slug`, `towns.slug`, unique per canton), so the old URL can move to the list with
 * the place filter (#66, R-21).
 */
final class LegacyTownLookup
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function id(string $cantonSlug, string $townSlug): ?string
    {
        $id = $this->connection->fetchOne(
            'SELECT t.id FROM towns t JOIN cantons c ON c.code = t.canton_code WHERE c.slug = :canton AND t.slug = :town',
            ['canton' => $cantonSlug, 'town' => $townSlug],
        );

        return \is_string($id) ? $id : null;
    }
}
