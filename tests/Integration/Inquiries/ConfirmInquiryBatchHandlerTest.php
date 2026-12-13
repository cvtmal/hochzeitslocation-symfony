<?php

declare(strict_types=1);

namespace App\Tests\Integration\Inquiries;

use App\Factory\InquiryFactory;
use App\Inquiries\Command\ConfirmInquiryBatch;
use App\Inquiries\CommandHandler\ConfirmInquiryBatchHandler;
use App\Inquiries\Entity\Inquiry;
use App\Inquiries\Mailer\InquiryMailer;
use App\Inquiries\Repository\InquiryRepository;
use App\Inquiries\ValueObject\MailStatus;
use App\Shared\Twig\SwissFormatExtension;
use App\Shared\Uid\EntityId;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Inquiries\RecordingMailer;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpKernel\Log\Logger;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * Built by hand like `DeliverInquiryHandlerTest`: `MailerInterface` is inlined in the test
 * container. The rendered mail: `InquiryMailerTest`.
 */
final class ConfirmInquiryBatchHandlerTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;

    private const NOW = '2026-06-01 12:00:00 UTC';

    private Connection $connection;
    private EntityManagerInterface $em;
    private InquiryRepository $inquiries;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
        $inquiries = self::getContainer()->get(InquiryRepository::class);
        self::assertInstanceOf(InquiryRepository::class, $inquiries);
        $this->inquiries = $inquiries;
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_three_delivered_rows_get_one_confirmation(): void
    {
        $mailer = new RecordingMailer();
        $ids = $this->batch(['Schloss Seeblick', 'Gut Weiden', 'Alte Mühle']);

        $this->handler($mailer)(new ConfirmInquiryBatch($ids));

        self::assertCount(1, $mailer->messages);
        $mail = $mailer->messages[0];
        self::assertInstanceOf(TemplatedEmail::class, $mail);
        self::assertSame(['anna@example.ch'], array_map(static fn (Address $to): string => $to->getAddress(), $mail->getTo()));
        self::assertSame(['Schloss Seeblick', 'Gut Weiden', 'Alte Mühle'], array_column($mail->getContext()['venues'], 'name'));
        foreach ($ids as $id) {
            self::assertSame(MailStatus::Sent, $this->reloaded($id)->guestMailStatus());
        }
    }

    public function test_a_second_dispatch_sends_nothing(): void
    {
        $mailer = new RecordingMailer();
        $ids = $this->batch(['Schloss Seeblick', 'Gut Weiden', 'Alte Mühle']);
        $handler = $this->handler($mailer);

        $handler(new ConfirmInquiryBatch($ids));
        $this->em->flush();
        $this->em->clear();
        $handler(new ConfirmInquiryBatch($ids));

        self::assertCount(1, $mailer->messages);
    }

    public function test_only_venues_that_got_the_inquiry_are_named(): void
    {
        $mailer = new RecordingMailer();
        $ids = $this->batch(['Schloss Seeblick', 'Gut Weiden']);
        $this->connection->executeStatement("UPDATE inquiries SET venue_mail_status = 'failed', guest_mail_status = 'skipped' WHERE id = ?", [$ids[1]]);

        $this->handler($mailer)(new ConfirmInquiryBatch($ids));

        self::assertCount(1, $mailer->messages);
        $mail = $mailer->messages[0];
        self::assertInstanceOf(TemplatedEmail::class, $mail);
        self::assertSame(['Schloss Seeblick'], array_column($mail->getContext()['venues'], 'name'));
        self::assertSame(MailStatus::Sent, $this->reloaded($ids[0])->guestMailStatus());
        self::assertSame(MailStatus::Skipped, $this->reloaded($ids[1])->guestMailStatus());
    }

    public function test_no_delivered_row_sends_nothing(): void
    {
        $mailer = new RecordingMailer();
        $ids = $this->batch(['Schloss Seeblick']);
        $this->connection->executeStatement("UPDATE inquiries SET venue_mail_status = 'failed', guest_mail_status = 'skipped' WHERE id = ?", [$ids[0]]);

        $this->handler($mailer)(new ConfirmInquiryBatch($ids));

        self::assertSame([], $mailer->messages);
    }

    public function test_a_failed_confirmation_marks_every_row_failed_and_logs_it(): void
    {
        $output = fopen('php://memory', 'w+');
        self::assertIsResource($output);
        $ids = $this->batch(['Schloss Seeblick', 'Gut Weiden', 'Alte Mühle']);

        $this->handler(new RecordingMailer(new TransportException('SMTP down')), new Logger(LogLevel::ERROR, $output))(new ConfirmInquiryBatch($ids));

        $log = (string) stream_get_contents($output, offset: 0);
        foreach ($ids as $id) {
            self::assertSame(MailStatus::Failed, $this->reloaded($id)->guestMailStatus());
            self::assertStringContainsString('[error] Inquiry '.$id.': the guest mail failed ('.TransportException::class.' at ', $log);
        }
        self::assertStringNotContainsString('anna', strtolower($log));
    }

    /**
     * Rows of one batch whose venue mails went out, as `DeliverInquiryHandler` leaves them.
     *
     * @param list<string> $venueNames
     *
     * @return list<string>
     */
    private function batch(array $venueNames): array
    {
        $batchId = EntityId::generate();
        $ids = [];
        foreach ($venueNames as $name) {
            $inquiry = InquiryFactory::createOne(['batchId' => $batchId, 'firstName' => 'Anna', 'email' => 'anna@example.ch']);
            $this->connection->executeStatement("UPDATE inquiries SET venue_name = ?, venue_mail_status = 'sent' WHERE id = ?", [$name, $inquiry->id()]);
            $ids[] = $inquiry->id();
        }
        $this->em->clear();

        return $ids;
    }

    private function handler(RecordingMailer $mailer, LoggerInterface $logger = new NullLogger()): ConfirmInquiryBatchHandler
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);
        $format = self::getContainer()->get(SwissFormatExtension::class);
        self::assertInstanceOf(SwissFormatExtension::class, $format);

        return new ConfirmInquiryBatchHandler(
            $this->inquiries,
            new InquiryMailer($mailer, $translator, $format, 'hallo@hochzeitslocation.ch', 'override@example.test'),
            new MockClock(self::NOW),
            $logger,
        );
    }

    private function reloaded(string $id): Inquiry
    {
        $this->em->flush();
        $this->em->clear();

        return $this->inquiries->get($id);
    }
}
