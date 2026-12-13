<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * The partial holds two hashes so Admin stays free of Venues; this test may know both (#65, P5).
 */
final class PackageBadgeTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{Package, string}>
     */
    public static function packageTones(): iterable
    {
        yield 'Premium' => [Package::Premium, 'green'];
        yield 'Standard' => [Package::Standard, 'blue'];
        yield 'Gratis' => [Package::Free, 'grey'];
    }

    /**
     * @return iterable<string, array{Award, string}>
     */
    public static function awardTones(): iterable
    {
        yield 'Empfehlung' => [Award::Empfehlung, 'amber'];
        yield 'Beliebte Location' => [Award::BeliebteLocation, 'pink'];
    }

    #[DataProvider('packageTones')]
    public function test_each_package_has_its_tone_and_no_second_pill_without_an_award(Package $package, string $tone): void
    {
        $html = $this->render(['package' => $package->value, 'label' => 'x']);

        self::assertStringContainsString('pill--'.$tone, $html);
        self::assertSame(1, substr_count($html, 'class="pill '));
        self::assertSame($html, $this->render(['package' => $package->value, 'label' => 'x', 'award' => null, 'award_label' => null]));
    }

    #[DataProvider('awardTones')]
    public function test_each_award_is_a_second_pill_with_its_tone(Award $award, string $tone): void
    {
        $html = $this->render(['package' => Package::Free->value, 'label' => 'Gratis', 'award' => $award->value, 'award_label' => 'Die Auszeichnung']);

        self::assertSame(2, substr_count($html, 'class="pill '));
        self::assertMatchesRegularExpression('#pill--grey">Gratis</span>\s+<span class="pill pill--'.$tone.'">Die Auszeichnung</span>#', $html);
    }

    public function test_the_lists_cover_every_package_and_award(): void
    {
        self::assertCount(\count(Package::cases()), iterator_to_array(self::packageTones()));
        self::assertCount(\count(Award::cases()), iterator_to_array(self::awardTones()));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(array $context): string
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->render('admin/components/_package_badge.html.twig', $context);
    }
}
