<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Theme;

use Entelechy\Architect\Tests\TestCase;

class ThemeAppearanceCssTest extends TestCase
{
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
