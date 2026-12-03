<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Style;

use Entelechy\Architect\Tests\TestCase;

class ReducedMotionCssTest extends TestCase
{
    public function test_architect_classed_elements_and_pseudo_elements_get_minimal_motion(): void
    {
        $css = file_get_contents(__DIR__.'/../../../resources/css/architect.css');
        $dist = file_get_contents(__DIR__.'/../../../resources/dist/architect.css');
        $this->assertIsString($css);
        $this->assertIsString($dist);

        $selector = ':where([class^="arch-"], [class*=" arch-"])';
        $this->assertStringContainsString($selector.'::before', $css);
        $this->assertStringContainsString($selector.'::after', $css);
        $this->assertStringContainsString('animation-duration: 0.01ms !important;', $css);
        $this->assertStringContainsString('animation-iteration-count: 1 !important;', $css);
        $this->assertStringContainsString('transition-duration: 0.01ms !important;', $css);
        $this->assertStringContainsString('animation-duration:.01ms!important', $dist);
    }

    public function test_loading_indicators_and_fixed_state_transitions_have_explicit_reduced_motion_rules(): void
    {
        $css = file_get_contents(__DIR__.'/../../../resources/css/architect.css');
        $this->assertIsString($css);
        $this->assertMatchesRegularExpression('/@media \(prefers-reduced-motion: reduce\) \{\s*\.arch-skeleton,\s*\.arch-loader\[data-variant="spinner"\],\s*\.arch-btn--anim-spin i,\s*\.arch-btn--anim-spin svg,\s*\.arch-btn--anim-pulse,\s*\.arch-btn--loading::after \{ animation: none; \}/', $css);
        $this->assertMatchesRegularExpression('/@media \(prefers-reduced-motion: reduce\) \{\s*\.arch-row--deleting,.*?\.arch-switch-input::after \{ transition: none; \}/s', $css);
        $this->assertMatchesRegularExpression('/@media \(prefers-reduced-motion: reduce\) \{\s*\.arch-slide-over,\s*\.arch-panel,\s*\.arch-panel__window,\s*\.arch-panel-backdrop \{\s*transition-duration: 0s !important;\s*transition-delay: 0s !important;/s', $css);
        $this->assertMatchesRegularExpression('/@media \(prefers-reduced-motion: reduce\) \{\s*\.arch-dropdown-menu,\s*\.arch-breadcrumb-item__menu \{\s*transition-duration: 0s !important;\s*transition-delay: 0s !important;/s', $css);
    }
}
