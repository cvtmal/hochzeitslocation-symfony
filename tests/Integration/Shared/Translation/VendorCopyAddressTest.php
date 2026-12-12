<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\Translation;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * The framework's own German messages (form, validator, security) say "du" as well (R-32, #61): a CSRF or login
 * error on a public or `/konto` form shows them. `translations/validators.de.yaml` and `translations/security.de.yaml`
 * override the formal ones; this test reads the merged catalogue, so a vendor update that adds a "Sie" fails here.
 * A capitalised third-person "Sie" (a sentence start) needs its exact fragment in `THIRD_PERSON`.
 */
final class VendorCopyAddressTest extends KernelTestCase
{
    private const array DOMAINS = ['validators', 'security'];

    /** The address pattern of `App\Tests\Unit\Shared\PublicCopyAddressTest::REFUSED` (private there), copied. */
    private const string FORMAL_ADDRESS = '/\b(Sie|Ihr|Ihre|Ihrem|Ihren|Ihrer|Ihres|Ihnen)\b/u';

    /** Staff see these app keys only; excluded as in `PublicCopyAddressTest`. */
    private const array STAFF_KEY_PREFIXES = ['cms.', 'crm.'];

    /** Domain => id => fragments that are real third person; a fragment its message no longer holds fails. */
    private const array THIRD_PERSON = [
        'validators' => [
            'This value is too long. It should have {{ limit }} character or less.|This value is too long. It should have {{ limit }} characters or less.' => ['Sie sollte höchstens'],
            'This value is too short. It should have {{ limit }} character or more.|This value is too short. It should have {{ limit }} characters or more.' => ['Sie sollte mindestens'],
            'This XML payload is too large ({{ size }} bytes): it exceeds the limit of {{ limit }} bytes.' => ['Sie überschreitet'],
        ],
    ];

    public function test_framework_messages_hold_no_formal_address(): void
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorBagInterface::class, $translator);
        $catalogue = $translator->getCatalogue('de');

        $hits = [];

        foreach (self::DOMAINS as $domain) {
            $messages = $catalogue->all($domain);
            self::assertNotSame([], $messages, "The domain {$domain} holds no German message.");

            foreach (self::THIRD_PERSON[$domain] ?? [] as $id => $fragments) {
                foreach ($fragments as $fragment) {
                    if (!str_contains($messages[$id] ?? '', $fragment)) {
                        $hits[] = "{$domain}: {$id}: stale THIRD_PERSON entry \"{$fragment}\"";
                    }
                }
            }

            foreach ($messages as $id => $message) {
                $id = (string) $id;
                if (self::isStaffKey($id)) {
                    continue;
                }

                $addressed = str_replace(self::THIRD_PERSON[$domain][$id] ?? [], '', $message);
                if (1 === preg_match(self::FORMAL_ADDRESS, $addressed)) {
                    $hits[] = "{$domain}: {$id} => {$message}";
                }
            }
        }

        self::assertSame([], $hits);
    }

    private static function isStaffKey(string $id): bool
    {
        foreach (self::STAFF_KEY_PREFIXES as $prefix) {
            if (str_starts_with($id, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
