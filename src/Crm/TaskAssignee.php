<?php

declare(strict_types=1);

namespace App\Crm;

use App\Admin\Entity\AdminUser;
use App\Admin\Repository\AdminUserRepository;
use App\Crm\Entity\Deal;
use App\Crm\Exception\NoTaskAssignee;

/**
 * Who gets a task nobody wrote (D24): the first active one of the record's owners, else the oldest active admin. A
 * deactivated owner is a real case. A deal without a «Zuständig» is everybody's work, whoever owns its company, so its
 * tasks have no assignee (null).
 */
final class TaskAssignee
{
    public function __construct(private readonly AdminUserRepository $users)
    {
    }

    /**
     * @throws NoTaskAssignee when the deal has a «Zuständig» and nobody active can take the task
     */
    public function ofDeal(Deal $deal): ?AdminUser
    {
        if (null === $deal->owner()) {
            return null;
        }

        return $this->among($deal->owner(), $deal->company()->owner()) ?? throw NoTaskAssignee::forDeal($deal->id());
    }

    /**
     * For a task that only an admin can do, like writing an invoice.
     *
     * @throws NoTaskAssignee when the deal has a «Zuständig» and no admin is active
     */
    public function adminOfDeal(Deal $deal): ?AdminUser
    {
        if (null === $deal->owner()) {
            return null;
        }

        return $this->among() ?? throw NoTaskAssignee::forDeal($deal->id());
    }

    public function among(?AdminUser ...$owners): ?AdminUser
    {
        foreach ([...$owners, $this->users->oldestActiveAdmin()] as $candidate) {
            if (null !== $candidate && $candidate->isActive()) {
                return $candidate;
            }
        }

        return null;
    }
}
