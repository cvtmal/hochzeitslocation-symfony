<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\Mailer\SubmissionMailer;
use App\Contributions\ReadModel\UsableInvitation;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\Profession;
use Psr\Log\LogLevel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\Log\Logger;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;

final class SubmissionMailerTest extends KernelTestCase
{
    private const string ID = '01a2cd2b-07eb-774d-ad90-e4eed24cd949';
    private const array ANSWERS = [
        'full_name' => 'Anna Muster',
        'email' => 'anna@example.ch',
        'profession' => 'dj_music',
        'location' => ['text' => 'Unser <b>Garten</b>, Stäfa', 'venue' => null],
    ];

    public function test_the_person_gets_a_confirmation_without_a_link_to_the_questionnaire(): void
    {
        self::assertTrue(self::mailer()->sendConfirmation(self::invitation(), self::ANSWERS));

        $mail = self::sent();
        self::assertSame('anna@example.ch', $mail->getTo()[0]->getAddress());
        self::assertSame('hallo@hochzeitslocation.ch', $mail->getReplyTo()[0]->getAddress());
        self::assertSame('Deine Empfehlung ist angekommen', $mail->getSubject());
        $html = (string) $mail->getHtmlBody();
        self::assertStringContainsString('Hallo Anna', $html);
        self::assertStringContainsString('Erst nach deinem Okay geht er online.', $html);
        self::assertStringNotContainsString('/einladung/', $html);
    }

    public function test_staff_get_a_notice_that_leads_to_the_answers(): void
    {
        self::assertTrue(self::mailer()->sendNotice(self::invitation(), self::ANSWERS));

        $mail = self::sent();
        self::assertSame('hallo@hochzeitslocation.ch', $mail->getTo()[0]->getAddress());
        self::assertSame('anna@example.ch', $mail->getReplyTo()[0]->getAddress());
        self::assertSame('Fragebogen abgeschickt: Anna Muster', $mail->getSubject());
        $html = (string) $mail->getHtmlBody();
        self::assertStringContainsString('DJ und Musik', $html);
        self::assertStringContainsString('Unser &lt;b&gt;Garten&lt;/b&gt;, Stäfa', $html);
        self::assertStringNotContainsString('Thema', $html);
        self::assertMatchesRegularExpression('~href="https?://[^"/]+/admin/einladungen/'.self::ID.'"~', $html);
    }

    public function test_the_confirmation_of_a_guide_speaks_of_the_hochzeitstipp(): void
    {
        self::assertTrue(self::mailer()->sendConfirmation(self::guide(), self::ANSWERS));

        $mail = self::sent();
        self::assertSame('Dein Hochzeitstipp ist angekommen', $mail->getSubject());
        $html = (string) $mail->getHtmlBody();
        self::assertStringContainsString('danke für deinen Hochzeitstipp', $html);
        self::assertStringNotContainsString('Empfehlung', $html);
        self::assertStringNotContainsString('Erfahrungsbericht', $html);
    }

    public function test_the_notice_of_a_guide_names_the_topic(): void
    {
        self::assertTrue(self::mailer()->sendNotice(self::guide(), ['location' => null] + self::ANSWERS));

        $html = (string) self::sent()->getHtmlBody();
        self::assertStringContainsString('Thema', $html);
        self::assertStringContainsString('Regen &amp; Zelt', $html);
        self::assertStringNotContainsString('Location', $html);
    }

    public function test_a_refused_address_gives_false_and_a_log_line_without_personal_data(): void
    {
        $output = fopen('php://memory', 'w+');
        self::assertIsResource($output);
        $mailer = new SubmissionMailer(self::createStub(MailerInterface::class), self::createStub(TranslatorInterface::class), new Logger(LogLevel::ERROR, $output), 'info@example.ch');
        $answers = ['email' => 'anna ohne adresse'] + self::ANSWERS;

        self::assertFalse($mailer->sendConfirmation(self::invitation(), $answers));
        self::assertFalse($mailer->sendNotice(self::invitation(), $answers));

        $log = (string) stream_get_contents($output, offset: 0);
        self::assertSame(2, substr_count($log, self::ID));
        self::assertStringNotContainsStringIgnoringCase('anna', $log);
    }

    private static function invitation(): UsableInvitation
    {
        return new UsableInvitation(self::ID, InvitationKind::ExpertReport, 'Anna Muster', InvitationState::Submitted, Profession::DjMusic, null, null);
    }

    private static function guide(): UsableInvitation
    {
        return new UsableInvitation(self::ID, InvitationKind::Guide, 'Anna Muster', InvitationState::Submitted, Profession::DjMusic, null, null, 'Regen & Zelt');
    }

    private static function mailer(): SubmissionMailer
    {
        $mailer = self::getContainer()->get(SubmissionMailer::class);
        self::assertInstanceOf(SubmissionMailer::class, $mailer);

        return $mailer;
    }

    private static function sent(): Email
    {
        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);

        return $mail;
    }
}
