<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support;

use Entelechy\Architect\Support\Doctor\FocusRingAuditor;
use Entelechy\Architect\Support\FocusRing;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Config;

class FocusRingTest extends TestCase
{
    public function test_the_default_config_changes_nothing(): void
    {
        $this->assertSame('', FocusRing::css());
        $this->assertSame('', (string) FocusRing::styleTag());
        $this->assertSame([], FocusRing::problems());
    }

    public function test_a_single_colour_applies_to_both_themes(): void
    {
        $css = FocusRing::css(['color' => '#7c3aed']);

        $this->assertStringContainsString(':root{--arch-focus-ring-color:#7c3aed;}', $css);
        $this->assertStringContainsString('.dark,[data-theme="dark"]{--arch-focus-ring-color:#7c3aed;}', $css);
    }

    public function test_light_and_dark_colours_can_differ(): void
    {
        $css = FocusRing::css(['color' => ['light' => 'rgb(124, 58, 237)', 'dark' => 'hsl(270 90% 80%)']]);

        $this->assertStringContainsString(':root{--arch-focus-ring-color:rgb(124, 58, 237);}', $css);
        $this->assertStringContainsString('.dark,[data-theme="dark"]{--arch-focus-ring-color:hsl(270 90% 80%);}', $css);
    }

    public function test_named_colours_and_css_variables_are_accepted(): void
    {
        $this->assertStringContainsString('--arch-focus-ring-color:rebeccapurple', FocusRing::css(['color' => 'rebeccapurple']));
        $this->assertStringContainsString('--arch-focus-ring-color:var(--brand)', FocusRing::css(['color' => 'var(--brand)']));
    }

    public function test_anything_that_could_break_out_of_the_declaration_is_rejected(): void
    {
        foreach (['red;}body{display:none', 'url(https://evil.test/x)', 'expression(alert(1))', '</style><script>x</script>', '#fff !important', '', 'red blue', 5] as $bad) {
            $this->assertSame('', FocusRing::css(['color' => $bad]), var_export($bad, true));
            $this->assertNotSame([], FocusRing::problems(['color' => $bad]), var_export($bad, true));
        }
    }

    public function test_width_and_offset_are_whole_pixels_within_range(): void
    {
        $css = FocusRing::css(['width' => 3, 'offset' => '-2']);

        $this->assertStringContainsString('--arch-focus-ring-width:3px', $css);
        $this->assertStringContainsString('--arch-focus-ring-offset:-2px', $css);

        foreach ([0, 9, 2.5, 'wide', '3px', null] as $bad) {
            $this->assertStringNotContainsString('--arch-focus-ring-width', FocusRing::css(['width' => $bad]), var_export($bad, true));
        }

        $this->assertNotSame([], FocusRing::problems(['width' => 50]));
        $this->assertNotSame([], FocusRing::problems(['offset' => 'x']));
        $this->assertSame([], FocusRing::problems(['width' => null, 'offset' => null]));
    }

    public function test_always_high_contrast_uses_the_strong_ring_in_both_themes(): void
    {
        $css = FocusRing::css(['high_contrast' => 'always']);

        $this->assertStringContainsString(':root{--arch-focus-ring-width:3px;--arch-focus-ring-color:#000000;--arch-focus-ring-contrast:#ffffff;}', $css);
        $this->assertStringContainsString('.dark,[data-theme="dark"]{--arch-focus-ring-color:#ffffff;--arch-focus-ring-contrast:#000000;}', $css);
    }

    public function test_an_explicit_colour_wins_over_always_high_contrast(): void
    {
        $css = FocusRing::css(['high_contrast' => 'always', 'color' => '#ff0000']);

        $this->assertStringContainsString('--arch-focus-ring-width:3px', $css);
        $this->assertStringContainsString('--arch-focus-ring-color:#ff0000', $css);
        $this->assertStringNotContainsString('--arch-focus-ring-color:#000000', $css);
    }

    public function test_auto_leaves_the_os_preference_in_charge(): void
    {
        $this->assertSame('', FocusRing::css(['high_contrast' => 'auto']));
        $this->assertNotSame([], FocusRing::problems(['high_contrast' => 'sometimes']));
    }

    public function test_unknown_theme_keys_are_reported(): void
    {
        $problems = FocusRing::problems(['color' => ['light' => '#fff', 'sepia' => '#000']]);

        $this->assertCount(1, $problems);
        $this->assertStringContainsString('sepia', $problems[0]);
    }

    public function test_the_styles_directive_appends_the_overrides_after_the_stylesheet(): void
    {
        Config::set('architect.focus_ring', ['color' => '#7c3aed', 'width' => 3]);

        $html = Blade::render('@architectStyles');

        $this->assertStringContainsString('architect.css', $html);
        $this->assertStringContainsString('<style id="architect-focus-ring">', $html);
        $this->assertStringContainsString('--arch-focus-ring-color:#7c3aed', $html);
        $this->assertLessThan(strpos($html, 'architect-focus-ring'), strpos($html, 'architect.css'), 'the overrides come after the stylesheet so they win');
    }

    public function test_the_styles_directive_adds_nothing_without_overrides(): void
    {
        $this->assertStringNotContainsString('architect-focus-ring', Blade::render('@architectStyles'));
    }

    public function test_the_doctor_auditor_reports_bad_config(): void
    {
        $this->assertSame([], (new FocusRingAuditor)->findings());

        Config::set('architect.focus_ring', ['color' => 'url(x)', 'width' => 99]);

        $this->assertCount(2, (new FocusRingAuditor)->findings());
    }

    public function test_the_doctor_command_includes_the_check(): void
    {
        Config::set('architect.focus_ring', ['color' => 'not a colour']);

        $this->artisan('architect:doctor')->expectsOutputToContain('focus_ring.color')->assertFailed();
    }
}
