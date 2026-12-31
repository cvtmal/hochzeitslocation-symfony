<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\Profession;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * Keys of the `contributions` catalogue that are built at runtime, invisible to `debug:translation`.
 */
final class ContributionsTranslationKeysTest extends KernelTestCase
{
    public function test_runtime_keys_exist_in_the_catalogue(): void
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorBagInterface::class, $translator);
        $catalogue = $translator->getCatalogue('de');

        $keys = [];
        foreach (InvitationKind::cases() as $kind) {
            $keys[] = 'kind.'.$kind->value;
        }
        foreach (InvitationState::cases() as $state) {
            $keys[] = 'state.'.$state->value;
        }
        foreach (Profession::cases() as $profession) {
            $keys[] = 'profession.'.$profession->value;
        }

        foreach ($keys as $key) {
            self::assertTrue($catalogue->defines($key, 'contributions+intl-icu'), $key);
        }
    }
}
