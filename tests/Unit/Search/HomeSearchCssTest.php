<?php

declare(strict_types=1);

namespace App\Tests\Unit\Search;

use PHPUnit\Framework\TestCase;

/**
 * Two rules of the header's search that only a browser shows (review of PR #21); this keeps the values they hang on.
 */
final class HomeSearchCssTest extends TestCase
{
    /** A press focuses a button. If that made the slim bar big, the button would leave the pointer and lose the click. */
    public function test_a_focused_button_does_not_end_the_slim_bar(): void
    {
        self::assertStringContainsString('&[data-compact]:not(:has(.home-search__part :focus, ', $this->partial());
        self::assertStringNotContainsString('.home-search :focus', $this->partial());
    }

    /** The unseen radio is as wide as its container: without this that is the panel, which then scrolls sideways. */
    public function test_a_tile_holds_its_radio(): void
    {
        self::assertMatchesRegularExpression('/\.search-panel--tiles \{.+?\n    \.search-option \{[^}]*position: relative;/s', $this->partial());
    }

    private function partial(): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 3).'/assets/styles/layout/_header.scss');
    }
}
