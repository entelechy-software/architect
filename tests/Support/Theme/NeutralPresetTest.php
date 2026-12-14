<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Theme;

use Entelechy\Architect\Support\Theme\Presets;
use Entelechy\Architect\Support\Theme\Theme;
use Entelechy\Architect\Support\Theme\Themes;
use Entelechy\Architect\Tests\TestCase;

class NeutralPresetTest extends TestCase
{
    public function test_the_preset_is_a_valid_theme_with_no_dropped_values(): void
    {
        $theme = Theme::fromConfig('neutral', Presets::neutral());

        $this->assertSame([], $theme->problems);
        $this->assertSame('Neutral', $theme->label);
        $this->assertNotSame($theme->light, $theme->dark);
        $this->assertSame(count(Presets::neutral()['light']), count($theme->light));
        $this->assertSame(count(Presets::neutral()['dark']), count($theme->dark));
    }

    public function test_listing_the_preset_is_the_only_way_it_takes_effect(): void
    {
        config(['architect.themes' => [], 'architect.default_theme' => null]);
        $themes = app(Themes::class);
        $themes->refresh();
        $this->assertNull($themes->get('neutral'));
        $this->assertNull($themes->active());

        config(['architect.themes' => ['neutral' => Presets::neutral()], 'architect.default_theme' => 'neutral']);
        $themes->refresh();
        $this->assertSame('neutral', $themes->activeName());
        $this->assertSame([], $themes->problems());
        $this->assertStringContainsString('--arch-color-primary:#171717', $themes->styleTag()->toHtml());
        $this->assertStringContainsString('--arch-color-primary:#e5e5e5', $themes->styleTag()->toHtml());
    }

    public function test_every_light_appearance_token_that_the_stylesheet_re_derives_in_dark_is_also_set_in_dark(): void
    {
        // Light values sit on :root, so a token left out of dark would beat the stylesheet's own dark rule on <html class="dark">.
        $preset = Presets::neutral();

        foreach (['--arch-color-tag-background', '--arch-color-primary-muted-background', '--arch-color-link-primary', '--arch-color-link-primary-hover', '--arch-focus-ring-color', '--arch-focus-ring-contrast'] as $token) {
            $this->assertArrayHasKey($token, $preset['light'], $token);
            $this->assertArrayHasKey($token, $preset['dark'], $token);
        }
    }

    public function test_text_and_primary_pairs_meet_wcag_aa_in_both_appearances(): void
    {
        $preset = Presets::neutral();

        foreach (['light', 'dark'] as $appearance) {
            $tokens = $preset[$appearance];
            foreach ([
                ['--arch-color-text', '--arch-color-surface'],
                ['--arch-color-text', '--arch-color-surface-alt'],
                ['--arch-color-text-muted', '--arch-color-surface'],
                ['--arch-color-text-muted', '--arch-color-surface-alt'],
                ['--arch-color-primary-contrast', '--arch-color-primary'],
                ['--arch-color-secondary-contrast', '--arch-color-secondary'],
                ['--arch-color-secondary-text', '--arch-color-secondary-muted'],
            ] as [$foreground, $background]) {
                $this->assertGreaterThanOrEqual(4.5, $this->contrast($tokens[$foreground], $tokens[$background]), "{$appearance}: {$foreground} on {$background}");
            }
            foreach (['--arch-color-surface', '--arch-color-surface-alt'] as $surface) {
                $this->assertGreaterThanOrEqual(3.0, $this->contrast($tokens['--arch-focus-ring-color'], $tokens[$surface]), "{$appearance}: focus ring on {$surface}");
            }
        }

        // Filled semantic controls take their label from -contrast (white unless a theme sets it), and the semantic colours double as text.
        foreach (['light', 'dark'] as $appearance) {
            foreach (['success', 'warning', 'danger', 'info'] as $name) {
                $fill = $preset[$appearance]["--arch-color-{$name}"];
                $label = $preset[$appearance]["--arch-color-{$name}-contrast"] ?? '#ffffff';
                $this->assertGreaterThanOrEqual(4.5, $this->contrast($label, $fill), "{$appearance}: label on {$name}");
                $this->assertGreaterThanOrEqual(4.5, $this->contrast($fill, $preset[$appearance]['--arch-color-surface']), "{$appearance}: {$name} as text");
            }
        }
    }

    public function test_the_secondary_tokens_default_to_the_greys_the_gray_variants_always_used(): void
    {
        $css = file_get_contents(__DIR__.'/../../../resources/css/architect.css');
        $this->assertIsString($css);

        foreach (['secondary: ' => '#6b7280', 'secondary-contrast: ' => '#ffffff', 'secondary-muted: ' => '#f3f4f6', 'secondary-text: ' => '#4b5563', 'secondary-border: ' => '#d1d5db'] as $token => $value) {
            $this->assertMatchesRegularExpression('/--arch-color-'.preg_quote($token, '/').'\s*'.$value.';/', $css, $token);
        }
        $this->assertStringContainsString('.arch-badge[data-variant="soft"][data-color="gray"]    { background-color: var(--arch-color-secondary-muted); color: var(--arch-color-secondary-text); }', $css);
        $this->assertStringContainsString('.arch-btn-outline-secondary:hover:not(:disabled) { background-color: var(--arch-color-secondary);', $css);
    }

    private function contrast(string $a, string $b): float
    {
        [$lighter, $darker] = [$this->luminance($a), $this->luminance($b)];
        if ($lighter < $darker) {
            [$lighter, $darker] = [$darker, $lighter];
        }

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    private function luminance(string $hex): float
    {
        $channels = array_map(static function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
