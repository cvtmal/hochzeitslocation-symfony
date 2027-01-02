<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal;

use App\Admin\Entity\AdminUser;
use App\Portal\Entity\PortalUser;
use App\Portal\Entity\Submission;
use App\Venues\Entity\Venue;
use PHPUnit\Framework\TestCase;

final class SubmissionTest extends TestCase
{
    public function test_a_rejected_entry_that_comes_again_keeps_its_first_day(): void
    {
        $manager = new PortalUser('018f0000-0000-7000-8000-000000000001', 'nora@example.ch', 'Nora', 'Keller');
        $submission = new Submission($this->createStub(Venue::class), new \DateTimeImmutable('2027-06-01'));
        self::assertNull($submission->firstSubmittedAt());

        $submission->submit($manager, $first = new \DateTimeImmutable('2027-06-30 20:00 UTC'));
        $submission->reject($this->createStub(AdminUser::class), 'Bitte ein Foto.', new \DateTimeImmutable('2027-07-02'));
        $submission->submit($manager, $second = new \DateTimeImmutable('2027-07-05'));

        self::assertSame($first, $submission->firstSubmittedAt());
        self::assertSame($second, $submission->submittedAt());
    }
}
