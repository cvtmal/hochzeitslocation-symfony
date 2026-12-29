<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use Doctrine\DBAL\Connection;

/**
 * The authors a guide (#80) or an Erfahrungsbericht (#22) may name, for the forms' select: name → id, by name.
 */
final class AuthorChoices
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return array<string, string> name → id
     */
    public function all(): array
    {
        $choices = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name FROM authors ORDER BY name, slug') as $row) {
            $choices[(string) $row['name']] = (string) $row['id'];
        }

        return $choices;
    }
}
