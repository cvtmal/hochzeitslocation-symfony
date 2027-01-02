<?php

declare(strict_types=1);

namespace App\Tests\Unit\Crm;

use App\Crm\Command\CreateCompany;
use App\Crm\Command\CreateCompanyForVenue;
use App\Crm\Command\RecordPackageRequest;
use App\Crm\EventListener\RecordPackageRequestListener;
use App\Crm\ReadModel\PackageRequestLocationQuery;
use App\Crm\ReadModel\SignupDealQuery;
use App\Crm\ReadModel\VenueCompanyQuery;
use App\Crm\SignupLocation;
use App\Portal\Event\PackageRequested;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use Symfony\Component\HttpKernel\Log\Logger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

final class RecordPackageRequestListenerTest extends TestCase
{
    public function test_it_records_the_request_on_the_location_that_knows_the_address(): void
    {
        $bus = $this->recordingBus();

        (new RecordPackageRequestListener($bus, $this->locations('company-1'), $this->signupLocation($bus), $this->signups(), new NullLogger()))($this->event());

        self::assertCount(1, $bus->messages);
        $this->assertRecorded($bus->messages[0], 'company-1');
    }

    public function test_without_a_location_it_creates_one_from_the_eintrag_with_that_inquiry_address(): void
    {
        $bus = $this->recordingBus();

        (new RecordPackageRequestListener($bus, $this->locations(false, 'venue-1'), $this->signupLocation($bus), $this->signups(), new NullLogger()))($this->event());

        self::assertCount(2, $bus->messages);
        self::assertInstanceOf(CreateCompanyForVenue::class, $bus->messages[0]);
        self::assertSame('venue-1', $bus->messages[0]->venueId);
        $this->assertRecorded($bus->messages[1], $bus->messages[0]->companyId);
    }

    public function test_without_a_location_and_an_eintrag_it_creates_a_location_by_hand(): void
    {
        $bus = $this->recordingBus();

        (new RecordPackageRequestListener($bus, $this->locations(false, false), $this->signupLocation($bus), $this->signups(), new NullLogger()))($this->event());

        self::assertCount(2, $bus->messages);
        self::assertInstanceOf(CreateCompany::class, $bus->messages[0]);
        self::assertEquals(
            new CreateCompany($bus->messages[0]->id, 'Schloss Seeblick', phone: '044 123 45 67', email: 'anna@example.ch'),
            $bus->messages[0],
        );
        $this->assertRecorded($bus->messages[1], $bus->messages[0]->id);
    }

    /**
     * The text the app's default logger writes, which is the message with its placeholders filled.
     */
    #[DataProvider('failures')]
    public function test_a_failure_never_escapes_and_is_logged_without_its_message(\Throwable $failure, string $class): void
    {
        $bus = new class($failure) implements MessageBusInterface {
            public function __construct(private readonly \Throwable $failure)
            {
            }

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                throw $this->failure;
            }
        };
        $output = fopen('php://memory', 'w+');
        self::assertIsResource($output);

        (new RecordPackageRequestListener($bus, $this->locations('company-1'), $this->signupLocation($bus), $this->signups(), new Logger(LogLevel::ERROR, $output)))($this->event());

        $line = (string) stream_get_contents($output, offset: 0);
        self::assertStringContainsString('[error] Package request request-1: writing it to the CRM failed ('.$class.' at '.__FILE__.':', $line);
        self::assertStringNotContainsString('anna', $line);
    }

    /**
     * @return iterable<string, array{\Throwable, class-string}>
     */
    public static function failures(): iterable
    {
        $wrapped = new \DomainException('Duplicate key: anna@example.ch.');
        $command = new CreateCompanyForVenue('venue-1', 'company-1');

        yield 'an exception' => [new \RuntimeException('The CRM is down, anna@example.ch.'), \RuntimeException::class];
        yield 'an error' => [new \TypeError('anna@example.ch is not a string.'), \TypeError::class];
        yield 'a handler failure, unwrapped' => [new HandlerFailedException(new Envelope($command), [$wrapped]), \DomainException::class];
    }

    public function test_a_failing_lookup_never_escapes_and_dispatches_nothing(): void
    {
        $bus = $this->recordingBus();
        $connection = self::createStub(Connection::class);
        $connection->method('fetchOne')->willThrowException(new \RuntimeException('The database is down, anna@example.ch.'));
        $output = fopen('php://memory', 'w+');
        self::assertIsResource($output);

        (new RecordPackageRequestListener($bus, new PackageRequestLocationQuery($connection), $this->signupLocation($bus), $this->signups(), new Logger(LogLevel::ERROR, $output)))($this->event());

        self::assertSame([], $bus->messages);
        $line = (string) stream_get_contents($output, offset: 0);
        self::assertStringContainsString('[error] Package request request-1: writing it to the CRM failed ('.\RuntimeException::class.' at '.__FILE__.':', $line);
        self::assertStringNotContainsString('anna', $line);
    }

    /**
     * The entry takes the request's id, the task a new one, and the address goes on as the person typed it.
     */
    private function assertRecorded(object $message, string $companyId): void
    {
        self::assertInstanceOf(RecordPackageRequest::class, $message);
        self::assertNotSame('', $message->taskId);
        self::assertNotSame('request-1', $message->taskId);
        self::assertNotSame($companyId, $message->taskId);
        self::assertEquals(
            new RecordPackageRequest('request-1', $message->taskId, $companyId, Package::Premium, 'Anna Meier', 'Schloss Seeblick', ' Anna@Example.ch ', '044 123 45 67', 'Bitte ruft mich an.'),
            $message,
        );
    }

    /**
     * @return MessageBusInterface&object{messages: list<object>}
     */
    private function recordingBus(): MessageBusInterface
    {
        return new class implements MessageBusInterface {
            /** @var list<object> */
            public array $messages = [];

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                $this->messages[] = $message;

                return new Envelope($message);
            }
        };
    }

    /**
     * The real query on a stubbed connection, because the class is final. The listener asks for the Location first and
     * for the Eintrag only without one, so the answers come in that order; false is "no row".
     */
    private function locations(string|false $companyId, string|false $venueId = false): PackageRequestLocationQuery
    {
        $connection = self::createStub(Connection::class);
        $connection->method('fetchOne')->willReturn($companyId, $venueId);

        return new PackageRequestLocationQuery($connection);
    }

    /**
     * A request without a venue never asks for the company of one, so an answer from here would show in the result.
     */
    private function venueCompanies(): VenueCompanyQuery
    {
        $connection = self::createStub(Connection::class);
        $connection->method('fetchOne')->willReturn('company-of-a-venue');

        return new VenueCompanyQuery($connection);
    }

    private function event(): PackageRequested
    {
        return new PackageRequested('request-1', 'Anna Meier', 'Schloss Seeblick', ' Anna@Example.ch ', '044 123 45 67', Package::Premium, 'Bitte ruft mich an.');
    }

    private function signupLocation(MessageBusInterface $bus): SignupLocation
    {
        return new SignupLocation($this->venueCompanies(), $this->locations(false), $bus);
    }

    private function signups(): SignupDealQuery
    {
        return new SignupDealQuery(self::createStub(Connection::class));
    }
}
