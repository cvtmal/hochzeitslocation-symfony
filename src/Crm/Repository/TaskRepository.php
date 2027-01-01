<?php

declare(strict_types=1);

namespace App\Crm\Repository;

use App\Crm\Entity\Task;
use App\Crm\ValueObject\TaskKind;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Task>
 */
class TaskRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Task::class);
    }

    /**
     * Loads the task under `SELECT … FOR UPDATE` (inside the bus transaction), or null when it is gone.
     */
    public function lock(string $id): ?Task
    {
        return Uuid::isValid($id) ? $this->find($id, LockMode::PESSIMISTIC_WRITE) : null;
    }

    /**
     * The one renewal task of a deal's running term, done or not (`uk_crm_tasks_renewal`). The roll takes the mark off a
     * done one.
     */
    public function renewalOf(string $dealId): ?Task
    {
        return $this->findOneBy(['deal' => $dealId, 'isRenewal' => true]);
    }

    /**
     * The one invoice task of a deal, done or not (`uk_crm_tasks_invoice`).
     */
    public function invoiceOf(string $dealId): ?Task
    {
        return $this->findOneBy(['deal' => $dealId, 'kind' => TaskKind::Invoice]);
    }

    /**
     * The open task to invoice a deal's next term; `uk_crm_tasks_open_kind` allows one.
     */
    public function openRenewalInvoiceOf(string $dealId): ?Task
    {
        return $this->findOneBy(['deal' => $dealId, 'kind' => TaskKind::RenewalInvoice, 'doneAt' => null]);
    }

    /**
     * The open task to downgrade a cancelled deal's Eintrag; `uk_crm_tasks_open_kind` allows one.
     */
    public function openDowngradeOf(string $dealId): ?Task
    {
        return $this->findOneBy(['deal' => $dealId, 'kind' => TaskKind::Downgrade, 'doneAt' => null]);
    }
}
