<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Crm\Command\RecordPackageRequest;
use App\Crm\Entity\Activity;
use App\Crm\Entity\ActivityCompany;
use App\Crm\Entity\ActivityType;
use App\Crm\Entity\Task;
use App\Crm\Exception\NoTaskAssignee;
use App\Crm\Repository\CompanyRepository;
use App\Crm\TaskAssignee;
use App\Crm\ValueObject\TaskDueDate;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Translation\EnabledLocale;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Writes the `Activity` and its link itself, as `IngestInquiryHandler` does: `LogActivity` refuses a non-composable
 * type. Nobody on staff wrote the entry or the task, so the entry has no actor and the task no `createdBy`; the
 * assignee is the Location's owner, else the oldest admin. The request is stored nowhere else, so the body holds what
 * the visitor typed. The title names the package, and the timeline shows the title above the body.
 */
final class RecordPackageRequestHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly TaskAssignee $assignees,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        private readonly EnabledLocale $locales,
    ) {
    }

    public function __invoke(RecordPackageRequest $command): void
    {
        $company = $this->companies->get($command->companyId);
        // Before the first persist: the listener swallows this failure, and an entry already handed to the entity
        // manager would be written without its task by the next flush of the same request.
        $assignee = $this->assignees->among($company->owner()) ?? throw NoTaskAssignee::forCompany($company->id());
        $now = $this->clock->now();

        $activity = new Activity(
            $command->activityId,
            $this->em->getReference(ActivityType::class, ActivityType::PACKAGE_REQUEST) ?? throw new \LogicException('ActivityType has no subclass, so a reference always resolves.'),
            $now,
            null,
            $this->line('activity.package_request.title', ['package' => $command->package->value]),
            $this->body($command),
        );
        $this->em->persist($activity);
        $this->em->persist(new ActivityCompany($activity, $company));

        $this->em->persist(new Task(
            $command->taskId,
            $this->line('task.package_request_title', ['location' => $command->location]),
            TaskDueDate::daysAfter($now, RecordPackageRequest::DUE_AFTER_DAYS),
            $assignee,
            null,
            company: $company,
        ));
    }

    private function body(RecordPackageRequest $command): string
    {
        $lines = [
            $this->line('activity.package_request.name', ['name' => $command->name]),
            $this->line('activity.package_request.location', ['location' => $command->location]),
            $this->line('activity.package_request.email', ['email' => $command->email]),
        ];
        if (null !== $command->phone && '' !== $command->phone) {
            $lines[] = $this->line('activity.package_request.phone', ['phone' => $command->phone]);
        }
        if (null !== $command->message && '' !== $command->message) {
            $lines[] = '';
            $lines[] = $this->line('activity.package_request.message', ['message' => $command->message]);
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function line(string $key, array $parameters): string
    {
        return $this->translator->trans($key, $parameters, 'crm', $this->locales->default());
    }
}
