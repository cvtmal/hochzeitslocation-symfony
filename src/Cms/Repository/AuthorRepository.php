<?php

declare(strict_types=1);

namespace App\Cms\Repository;

use App\Cms\Entity\Author;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Author>
 */
class AuthorRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Author::class);
    }

    public function findOneBySlug(string $slug): ?Author
    {
        return $this->findOneBy(['slug' => $slug]);
    }
}
