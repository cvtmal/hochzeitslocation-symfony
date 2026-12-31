<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\Command\SendInvitation;
use App\Contributions\Exception\InvitationNotSendable;
use App\Contributions\Mailer\InvitationMailer;
use App\Factory\InvitationFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use Psr\Log\LogLevel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpKernel\Log\Logger;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;

final class InvitationMailerTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use RollsBackDatabase;

    public function test_the_mail_carries_the_personal_link_and_its_last_day(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $invitation = InvitationFactory::createOne(['email' => 'anna@example.ch']);

        self::assertTrue($this->dispatch($invitation->id()));

        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame('Deine Einladung von hochzeitslocation.ch', $mail->getSubject());
        self::assertSame('anna@example.ch', $mail->getTo()[0]->getAddress());
        $html = (string) $mail->getHtmlBody();
        self::assertStringContainsString('Hallo Anna', $html);
        self::assertStringNotContainsString('Muster', $html);
        self::assertMatchesRegularExpression('~href="https?://[^"/]+/einladung/'.$invitation->token().'"~', $html);
        self::assertMatchesRegularExpression('~bis am 0?2\.\D*(03\.|März )2027 gültig~u', $html);
    }

    public function test_an_invitation_that_cannot_be_used_or_has_no_address_is_not_sent(): void
    {
        $factory = InvitationFactory::new(['email' => 'anna@example.ch']);
        foreach ([InvitationFactory::createOne(), $factory->locked()->create(), $factory->expired()->create()] as $invitation) {
            try {
                $this->dispatch($invitation->id());
                self::fail('The invitation was sent.');
            } catch (HandlerFailedException $exception) {
                self::assertInstanceOf(InvitationNotSendable::class, $exception->getPrevious());
            }
        }
        self::assertEmailCount(0);
    }

    public function test_a_refused_address_gives_false_and_a_log_line_without_personal_data(): void
    {
        $invitation = InvitationFactory::createOne(['email' => 'anna ohne adresse']);
        $output = fopen('php://memory', 'w+');
        self::assertIsResource($output);
        $mailer = new InvitationMailer(self::createStub(MailerInterface::class), self::createStub(TranslatorInterface::class), new Logger(LogLevel::ERROR, $output), 'info@example.ch');

        self::assertFalse($mailer->send($invitation));

        $line = (string) stream_get_contents($output, offset: 0);
        self::assertStringContainsString($invitation->id(), $line);
        self::assertStringNotContainsString('anna', $line);
        self::assertStringNotContainsString($invitation->token(), $line);
    }

    private function dispatch(string $id): mixed
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus->dispatch(new SendInvitation($id))->last(HandledStamp::class)?->getResult();
    }
}
