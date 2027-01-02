<?php

declare(strict_types=1);

namespace App\Tests\Integration\Portal;

use App\Portal\Mailer\PortalMailer;
use App\Portal\ValueObject\PackageOrder;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mime\Email;

/**
 * The four mails of the review (#45, POR-12, POR-13), staff's notice of an access request (`portal-b4-followups`)
 * and staff's notice of a package request (#67).
 * The `rejected` row links to the entry flow's `uebersicht`, both notices to #43's `admin_portal_review`.
 */
final class PortalMailerOnboardingTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{\Closure(PortalMailer): bool, string, string, list<string>}>
     */
    public static function mails(): iterable
    {
        yield 'submitted' => [
            static fn (PortalMailer $mailer): bool => $mailer->sendLocationSubmitted('anna@example.ch', 'Anna', 'Seehaus Meilen', self::order(null)),
            'anna@example.ch',
            'Wir prüfen Seehaus Meilen',
            ['Hallo Anna', '/konto'],
        ];
        yield 'notice' => [
            static fn (PortalMailer $mailer): bool => $mailer->sendLocationNotice('Seehaus Meilen', 'Anna Meier', 'anna@example.ch', self::order(null)),
            'contact',
            'Neue Location zur Prüfung: Seehaus Meilen',
            ['Anna Meier', 'anna@example.ch', 'tab=neu'],
        ];
        yield 'access request notice' => [
            static fn (PortalMailer $mailer): bool => $mailer->sendAccessRequestNotice('Seehaus Meilen', 'Anna Meier', 'anna@example.ch'),
            'contact',
            'Neue Zugriffsanfrage: Seehaus Meilen',
            ['Für Seehaus Meilen liegt eine neue Zugriffsanfrage vor.', 'Anna Meier', 'anna@example.ch', '/admin/pruefung?tab=requests'],
        ];
        yield 'package request notice' => [
            static fn (PortalMailer $mailer): bool => $mailer->sendPackageRequestNotice('Anna Meier', 'Seehaus Meilen', 'anna@example.ch', '044 123 45 67', 'Premium', 'Bitte ruft mich am Nachmittag an.'),
            'contact',
            'Neue Paketanfrage: Seehaus Meilen',
            ['Seehaus Meilen fragt das Paket Premium an.', 'Anna Meier', 'anna@example.ch', '044 123 45 67', 'Bitte ruft mich am Nachmittag an.'],
        ];
        yield 'accepted' => [
            static fn (PortalMailer $mailer): bool => $mailer->sendLocationAccepted('anna@example.ch', 'Anna', 'Seehaus Meilen', 1234, self::order(null)),
            'anna@example.ch',
            'Seehaus Meilen ist online',
            ['Hallo Anna', '/konto/locations/1234'],
        ];
        yield 'rejected' => [
            static fn (PortalMailer $mailer): bool => $mailer->sendLocationRejected('anna@example.ch', 'Anna', 'Seehaus Meilen', 1234, 'Die Fotos fehlen.'),
            'anna@example.ch',
            'Deine Location Seehaus Meilen',
            ['Hallo Anna', 'Die Fotos fehlen.', '/konto/locations/1234/eintragen/uebersicht'],
        ];
    }

    /**
     * @param \Closure(PortalMailer): bool $send
     * @param list<string>                 $body
     */
    #[DataProvider('mails')]
    public function test_a_mail_goes_out_with_its_subject_and_link(\Closure $send, string $to, string $subject, array $body): void
    {
        self::assertTrue($send($this->mailer()));

        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame($subject, $mail->getSubject());
        self::assertSame('contact' === $to ? $this->contactEmail() : $to, $mail->getTo()[0]->getAddress());
        $html = (string) $mail->getHtmlBody();
        foreach ($body as $text) {
            self::assertStringContainsString($text, $html);
        }
    }

    public function test_an_order_stands_in_the_three_mails_and_gratis_in_none(): void
    {
        foreach ([Package::Premium, null] as $package) {
            $this->mailer()->sendLocationSubmitted('anna@example.ch', 'Anna', 'Seehaus Meilen', self::order($package));
            $this->mailer()->sendLocationNotice('Seehaus Meilen', 'Anna Meier', 'anna@example.ch', self::order($package));
            $this->mailer()->sendLocationAccepted('anna@example.ch', 'Anna', 'Seehaus Meilen', 1234, self::order($package));
        }
        $texts = [];
        foreach (self::getMailerMessages() as $mail) {
            self::assertInstanceOf(Email::class, $mail);
            $texts[] = (string) preg_replace('/\s+/', ' ', (string) $mail->getTextBody());
        }

        self::assertCount(6, $texts);
        $line = 'Premium, CHF 325 im ersten Jahr, zzgl. MWST';
        self::assertStringContainsString($line, $texts[0]);
        self::assertStringContainsString('Ab dem zweiten Jahr kostet es CHF 650 pro Jahr', $texts[0]);
        self::assertStringContainsString('bis 30 Tage vor dem Ende', $texts[0]);
        self::assertStringContainsString($line, $texts[1]);
        self::assertStringContainsString('Du hast das Paket Premium bestellt. Die Rechnung dafür kommt separat per E-Mail.', $texts[2]);
        foreach (\array_slice($texts, 3) as $gratis) {
            self::assertDoesNotMatchRegularExpression('/CHF|bestell|Rechnung/i', $gratis);
        }
    }

    public function test_an_invalid_address_gives_false(): void
    {
        self::assertFalse($this->mailer()->sendLocationSubmitted('keine adresse', 'Anna', 'Seehaus Meilen', self::order(null)));

        self::assertEmailCount(0);
    }

    private static function order(?Package $package): PackageOrder
    {
        return PackageOrder::of($package, null, new \DateTimeImmutable('2027-01-15'));
    }

    private function mailer(): PortalMailer
    {
        $mailer = self::getContainer()->get(PortalMailer::class);
        self::assertInstanceOf(PortalMailer::class, $mailer);

        return $mailer;
    }

    private function contactEmail(): string
    {
        $email = self::getContainer()->getParameter('site.contact_email');
        self::assertIsString($email);

        return $email;
    }
}
