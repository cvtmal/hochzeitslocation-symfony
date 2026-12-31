<?php

declare(strict_types=1);

namespace App\Portal\Repository;

use App\Portal\Entity\EntryDraft;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<EntryDraft>
 */
class EntryDraftRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EntryDraft::class);
    }

    /**
     * Locked, so a double click that ends the first chapter twice finds the draft once. Null as well for a draft of
     * another manager.
     */
    public function lock(string $id, string $portalUserId): ?EntryDraft
    {
        $draft = $this->find($id, LockMode::PESSIMISTIC_WRITE);

        return true === $draft?->belongsTo($portalUserId) ? $draft : null;
    }

    /**
     * The manager's draft without an answer, which a new start takes up again.
     */
    public function emptyOf(string $portalUserId): ?EntryDraft
    {
        $id = $this->getEntityManager()->getConnection()->fetchOne(
            "SELECT id FROM portal_entry_drafts WHERE portal_user_id = ? AND answers = '{}'::jsonb ORDER BY id LIMIT 1",
            [$portalUserId],
        );

        return false === $id ? null : $this->find((string) $id);
    }
}
