<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support;

use Entelechy\Architect\Tests\TestCase;

class ControlDefaultSizingTest extends TestCase
{
    private function rule(string $selector): string
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/architect.css');
        $this->assertSame(1, preg_match('/^'.preg_quote($selector, '/').' \{([^\n]*)\}$/m', $css, $m), "{$selector} rule not found");

        return $m[1];
    }

    public function test_an_unsized_button_still_gets_padding_and_a_small_font(): void
    {
        $rule = $this->rule('.arch-button');

        $this->assertStringContainsString('px-4 py-2', $rule);
        $this->assertStringContainsString('text-sm', $rule);
        $this->assertStringContainsString('whitespace-nowrap', $rule);
    }

    public function test_an_unsized_badge_still_gets_padding_and_a_small_font(): void
    {
        $rule = $this->rule('.arch-badge');

        $this->assertStringContainsString('px-2.5 py-0.5', $rule);
        $this->assertStringContainsString('text-xs', $rule);
        $this->assertStringContainsString('whitespace-nowrap', $rule);
    }

    public function test_the_shipped_stylesheet_carries_the_defaults(): void
    {
        $dist = (string) file_get_contents(dirname(__DIR__, 2).'/resources/dist/architect.css');

        $this->assertMatchesRegularExpression('/\.arch-button\{[^}]*padding:\.5rem 1rem/', $dist);
        $this->assertMatchesRegularExpression('/\.arch-badge\{[^}]*padding:\.125rem \.625rem/', $dist);
    }
}
