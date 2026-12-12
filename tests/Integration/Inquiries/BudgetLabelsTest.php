<?php

declare(strict_types=1);

namespace App\Tests\Integration\Inquiries;

use App\Inquiries\ValueObject\Budget;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Keys built at runtime are invisible to debug:translation (.claude/rules/i18n.md). The key
 * `'120_200'` is quoted in the catalogue: unquoted, YAML reads the integer 120200.
 */
final class BudgetLabelsTest extends KernelTestCase
{
    public function test_every_budget_has_a_german_label(): void
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        $labels = [];
        foreach (Budget::cases() as $budget) {
            $labels[$budget->value] = $budget->trans($translator, 'de');
            self::assertNotSame('budget.'.$budget->value, $labels[$budget->value]);
        }

        self::assertSame([
            'under_120' => 'unter CHF 120',
            '120_200' => 'CHF 120–200',
            'over_200' => 'über CHF 200',
            'open' => 'noch offen',
        ], $labels);
    }
}
