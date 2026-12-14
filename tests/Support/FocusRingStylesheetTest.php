<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support;

use Entelechy\Architect\Tests\TestCase;

/**
 * Guards the focus ring in the stylesheet: the tokens, the single universal rule, the OS-preference
 * overrides, and the contrast the default colours promise. (Behaviour in a real browser is covered by the e2e run.)
 */
class FocusRingStylesheetTest extends TestCase
{
    private string $source;

    private string $dist;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = (string) file_get_contents(__DIR__.'/../../resources/css/architect.css');
        $this->dist = (string) file_get_contents(__DIR__.'/../../resources/dist/architect.css');
    }

    private function token(string $name, string $block): string
    {
        $this->assertSame(1, preg_match('/'.preg_quote($name, '/').':\s*(#[0-9a-fA-F]{6})/', $block, $m), "{$name} is not a hex colour in its block");

        return $m[1];
    }

    private function block(string $selector): string
    {
        $this->assertSame(1, preg_match('/^'.preg_quote($selector, '/').' \{(.*?)^\}/ms', $this->source, $m), "no {$selector} block");

        return $m[1];
    }

    private function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(static function (string $part): float {
            $v = hexdec($part) / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    private function contrast(string $a, string $b): float
    {
        [$hi, $lo] = [max($this->luminance($a), $this->luminance($b)), min($this->luminance($a), $this->luminance($b))];

        return ($hi + 0.05) / ($lo + 0.05);
    }

    public function test_the_default_ring_meets_3_to_1_against_every_surface_in_both_themes(): void
    {
        $light = $this->block(':root');
        $dark = $this->block(':is(.dark, [data-theme="dark"])');

        $lightRing = $this->token('--arch-focus-ring-color', $light);
        foreach (['--arch-color-surface', '--arch-color-surface-alt'] as $surface) {
            $this->assertGreaterThanOrEqual(3.0, $this->contrast($lightRing, $this->token($surface, $light)), "light ring on {$surface}");
        }

        $darkRing = $this->token('--arch-focus-ring-color', $dark);
        foreach (['--arch-color-surface', '--arch-color-surface-alt'] as $surface) {
            $this->assertGreaterThanOrEqual(3.0, $this->contrast($darkRing, $this->token($surface, $dark)), "dark ring on {$surface}");
        }
    }

    public function test_the_old_low_contrast_ring_is_gone(): void
    {
        // sky-300 on white is 1.7:1, which fails WCAG 2.2 non-text contrast.
        $this->assertStringNotContainsString('#7dd3fc;   /* sky-300 — visible focus outline */', $this->source);
        $this->assertLessThan(3.0, $this->contrast('#7dd3fc', '#ffffff'));
    }

    public function test_every_token_exists_and_the_old_name_still_resolves(): void
    {
        foreach (['--arch-focus-ring-color', '--arch-focus-ring-contrast', '--arch-focus-ring-width', '--arch-focus-ring-offset'] as $token) {
            $this->assertStringContainsString($token.':', $this->block(':root'), $token);
        }

        $this->assertStringContainsString('--arch-color-focus-ring:    var(--arch-focus-ring-color)', $this->source);
    }

    public function test_the_ring_is_an_outline_on_focus_visible_so_it_survives_forced_colours_and_ignores_mouse_clicks(): void
    {
        $this->assertSame(1, preg_match('/\.arch-focus-ring:focus-visible,\n(.*?)\{\n(.*?)\n\}/s', $this->source, $m));
        $this->assertStringContainsString(':focus-visible', $m[1]);
        $this->assertStringContainsString('outline: var(--arch-focus-ring-width) solid var(--arch-focus-ring-color)', $m[2]);
        $this->assertStringContainsString('outline-offset: var(--arch-focus-ring-offset)', $m[2]);
        $this->assertStringNotContainsString(':focus,', $m[1]);
    }

    public function test_it_covers_architect_containers_and_the_engine_roots(): void
    {
        $this->assertStringContainsString('[data-arch-root]', $this->source);

        foreach (['table/engine', 'toolbar/engine', 'supersearch/engine', 'stats/engine', 'navigator/tabs', 'navigator/pills', 'navigator/buttons', 'navigator/sidebar'] as $view) {
            $this->assertStringContainsString('data-arch-root', (string) file_get_contents(__DIR__."/../../resources/views/{$view}.blade.php"), $view);
        }
    }

    public function test_the_os_preferences_are_handled(): void
    {
        $this->assertMatchesRegularExpression('/@media \(prefers-contrast: more\) \{.*?--arch-focus-ring-width:\s*3px.*?\}/s', $this->source);
        $this->assertMatchesRegularExpression('/@media \(forced-colors: active\) \{.*?--arch-focus-ring-color:\s*Highlight/s', $this->source);
    }

    public function test_opt_in_opt_out_and_inset_utilities_exist(): void
    {
        foreach (['.arch-focus-ring--inset', '.arch-focus-ring-within', '.arch-focus-ring-none'] as $class) {
            $this->assertStringContainsString($class, $this->source, $class);
            $this->assertStringContainsString($class, $this->dist, "{$class} in the built stylesheet");
        }
    }

    public function test_the_built_stylesheet_carries_the_ring_and_no_box_shadow_only_focus_rule(): void
    {
        $this->assertStringContainsString('outline:var(--arch-focus-ring-width) solid var(--arch-focus-ring-color)', $this->dist);
        $this->assertStringNotContainsString('box-shadow:0 0 0 2px var(--arch-color-focus-ring)', $this->dist);
    }

    public function test_outline_none_is_only_used_where_a_replacement_indicator_exists(): void
    {
        preg_match_all('/([^{}]+)\{[^{}]*outline:\s*none[^{}]*\}/', $this->source, $matches);

        foreach ($matches[1] as $selector) {
            $selector = trim(preg_replace('/\/\*.*?\*\//s', '', $selector));
            $this->assertMatchesRegularExpression(
                // The last four are inputs whose container draws the ring on :focus-within (command menu, combobox, input group, prompt input).
                '/^(\.arch-focus-ring-none|\.arch-popover > \.arch-popover__panel|\.arch-focus-ring-none :focus-visible|\.arch-command__input|\.arch-combobox__input|\.arch-input-group \.arch-input-group__control|\.arch-prompt-input__text)/',
                str_replace("\n", ' ', $selector),
                "outline: none on '{$selector}' removes the keyboard focus indicator; use .arch-focus-ring-none deliberately",
            );
        }
    }
}
