<?php

declare(strict_types=1);

namespace App\Tests\Integration\Seo;

use App\Seo\TitleChain;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class TitleChainTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{int, string}>
     */
    public static function fits(): iterable
    {
        yield '30 characters fit the town form' => [30, ' – Hochzeitslocation in Zürich'];
        yield '31 characters fall to the generic form' => [31, ' – Hochzeitslocation'];
        yield '40 characters still fit the generic form' => [40, ' – Hochzeitslocation'];
        yield '41 characters fall to the name alone' => [41, ''];
        yield '60 characters still fit the name alone' => [60, ''];
    }

    #[DataProvider('fits')]
    public function test_the_first_pattern_that_fits_wins(int $length, string $suffix): void
    {
        $name = str_repeat('x', $length);

        $title = $this->chain()->fit($this->townPatterns($name), $name, 'venue.title_name');

        self::assertSame($name.$suffix, $title);
        self::assertLessThanOrEqual(TitleChain::MAX, mb_strlen($title));
    }

    public function test_a_long_name_is_cut_at_a_word(): void
    {
        $name = str_repeat('Wort ', 12).'Ende';

        $title = $this->chain()->fit($this->townPatterns($name), $name, 'venue.title_name');

        self::assertSame(TitleChain::MAX, mb_strlen($title));
        self::assertSame(str_repeat('Wort ', 11).'Wort…', $title);
    }

    public function test_a_name_of_61_characters_is_cut(): void
    {
        $name = str_repeat('x', 19).' '.str_repeat('y', 41);

        $title = $this->chain()->fit($this->townPatterns($name), $name, 'venue.title_name');

        self::assertSame(str_repeat('x', 19).'…', $title);
    }

    public function test_one_endless_word_is_cut_at_the_limit(): void
    {
        $name = str_repeat('ü', 150);

        $title = $this->chain()->fit($this->townPatterns($name), $name, 'venue.title_name');

        self::assertSame(TitleChain::MAX, mb_strlen($title));
        self::assertStringEndsWith('ü…', $title);
    }

    public function test_the_default_last_resort_cuts_the_name_and_keeps_the_site_name(): void
    {
        $name = str_repeat('x', 19).' '.str_repeat('y', 21);
        self::assertSame(str_repeat('x', 19).'… | Hochzeitslocation', $this->chain()->fit([], $name));
    }

    /**
     * @return list<array{string, array<string, string>}>
     */
    private function townPatterns(string $name): array
    {
        return [
            ['venue.title_town', ['name' => $name, 'town' => 'Zürich']],
            ['venue.title_generic', ['name' => $name]],
            ['venue.title_name', ['name' => $name]],
        ];
    }

    private function chain(): TitleChain
    {
        $chain = self::getContainer()->get(TitleChain::class);
        self::assertInstanceOf(TitleChain::class, $chain);

        return $chain;
    }
}
