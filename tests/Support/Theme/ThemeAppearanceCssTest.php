<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Theme;

use Entelechy\Architect\Tests\TestCase;

class ThemeAppearanceCssTest extends TestCase
{
    public function test_outcome_panels_use_scoped_theme_tokens_for_each_variant(): void
    {
        $css = file_get_contents(__DIR__.'/../../../resources/css/architect.css');
        $this->assertIsString($css);
        $this->assertStringContainsString('.arch-outcome-panel { color: var(--arch-color-text); }', $css);
        foreach (['info', 'success', 'warning', 'danger'] as $type) {
            $this->assertStringContainsString('.arch-outcome-panel[data-type="'.$type.'"] { background-color: var(--arch-color-'.$type.'-muted-background); }', $css);
        }

    }

    public function test_soft_status_pills_follow_scoped_text_and_background_tokens(): void
    {
        $css = file_get_contents(__DIR__.'/../../../resources/css/architect.css');
        $this->assertIsString($css);
        foreach (['primary', 'success', 'warning', 'danger', 'info'] as $type) {
            $this->assertStringContainsString('.arch-status-pill[data-variant="soft"][data-color="'.$type.'"] { background-color: var(--arch-color-'.$type.'-muted-background); color: var(--arch-color-text); }', $css);
        }
    }

    public function test_light_scopes_reset_dark_appearance_tokens_and_custom_component_styles(): void
    {
        $css = file_get_contents(__DIR__.'/../../../resources/css/architect.css');
        $this->assertIsString($css);

        foreach ([
            '--arch-color-surface: var(--arch-theme-light-color-surface)',
            '--arch-color-surface-alt: var(--arch-theme-light-color-surface-alt)',
            '--arch-focus-ring-color: var(--arch-theme-light-focus-ring-color)',
            '--arch-color-link-success: var(--arch-theme-light-color-link-success)',
            '--arch-color-primary-muted-background: var(--arch-theme-light-color-primary-muted-background)',
            '--arch-theme-light-color-link-primary: var(--arch-color-primary)',
            '--arch-theme-light-color-primary-muted-background: var(--arch-color-primary-muted)',
            '--arch-theme-light-focus-ring-color: #1d4ed8',
            '.arch-explorer__notice { color: var(--arch-color-explorer-notice); background: var(--arch-color-explorer-notice-bg); }',
        ] as $rule) {
            $this->assertStringContainsString($rule, $css);
        }

        $this->assertStringNotContainsString('--arch-theme-light-color-surface: var(--arch-color-surface)', $css);
        $this->assertSame(1, substr_count($css, '.arch-dash-section.arch-section--drag-over {'));
        $this->assertStringNotContainsString('[data-theme="dark"] .arch-link', $css);
        $this->assertStringNotContainsString('.dark .arch-link', $css);
        $this->assertStringNotContainsString('[data-theme="dark"] [data-arch-bg=', $css);
    }
}
