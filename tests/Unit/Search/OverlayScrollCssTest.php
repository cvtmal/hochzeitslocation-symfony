<?php

declare(strict_types=1);

namespace App\Tests\Unit\Search;

use PHPUnit\Framework\TestCase;

/**
 * The filter dialog's title bar and footer must never cover a focused tile, chip or select (#41, WCAG 2.4.11). They stand
 * beside the scrolling body instead of over it, and the body's scroll padding is one constant: nothing depends on
 * `:focus-visible`, which Blink and WebKit also match on a select tapped by finger and which moved the page under the tap.
 */
final class OverlayScrollCssTest extends TestCase
{
    public function test_only_the_body_scrolls_and_no_bar_lies_over_it(): void
    {
        $overlay = (string) file_get_contents(\dirname(__DIR__, 3).'/assets/styles/components/_overlay.scss');
        $form = (string) file_get_contents(\dirname(__DIR__, 3).'/assets/styles/search/_filter-more.scss');

        self::assertMatchesRegularExpression('/\.overlay__header,\s*\.overlay__footer \{[^{}]*flex: none;/', $overlay);
        self::assertMatchesRegularExpression('/\.overlay__body \{[^{}]*overflow-y: auto;[^{}]*scroll-padding-block: 7rem;/', $overlay);
        self::assertSame(1, substr_count($overlay, 'scroll-padding'));
        self::assertStringNotContainsString('scroll-padding', $form);
        foreach ([$overlay, $form] as $scss) {
            self::assertStringNotContainsString('position: sticky', $scss);
            self::assertStringNotContainsString(':has(:focus-visible', $scss);
        }
    }
}
