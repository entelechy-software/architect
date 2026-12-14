<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Theme;

/**
 * Ready-made theme definitions a host opts into by listing them in `architect.themes`:
 *
 *   'themes' => ['neutral' => \Entelechy\Architect\Support\Theme\Presets::neutral()],
 *   'default_theme' => 'neutral',
 *
 * Nothing here is registered automatically, so existing configuration, themes and rendering are unchanged. A preset
 * is an ordinary theme array; adapt it with array_replace_recursive(Presets::neutral(), ['light' => [...]]).
 */
final class Presets
{
    /**
     * A restrained neutral appearance: grey surfaces, a near-black primary action in light and a near-white one in dark,
     * hairline borders, soft shadows and a moderate radius.
     *
     * Measured contrast (WCAG 2.x ratios): text 19.8:1 light / 19.0:1 dark on the surface; muted text 5.7:1 / 7.9:1 on the
     * surface and 5.3:1 / 7.1:1 on the alternate surface; the primary action label 17.2:1 / 14.2:1; the focus ring
     * 10.4:1 / 13.4:1; labels on filled success, warning, danger and info controls 4.8:1 or better in both appearances,
     * and the dark semantic colours as text on the dark surface 6.5:1 or better. The one deliberate exception: hairline
     * borders are quiet (1.3:1 light, 1.5:1 dark), so a host that needs 3:1 control boundaries sets
     * `--arch-color-border` darker.
     *
     * @return array{label: string, light: array<string, string>, dark: array<string, string>}
     */
    public static function neutral(): array
    {
        $shared = [
            '--arch-radius-sm' => '0.375rem',
            '--arch-radius-md' => '0.5rem',
            '--arch-radius-lg' => '0.625rem',
            '--arch-shadow-sm' => '0 1px 2px 0 rgb(0 0 0 / 0.05)',
            '--arch-shadow-md' => '0 2px 4px -1px rgb(0 0 0 / 0.06), 0 1px 2px -1px rgb(0 0 0 / 0.06)',
            '--arch-shadow-lg' => '0 10px 15px -3px rgb(0 0 0 / 0.08), 0 4px 6px -4px rgb(0 0 0 / 0.08)',
            '--arch-focus-ring-width' => '2px',
        ];

        return [
            'label' => 'Neutral',
            'light' => [
                ...$shared,
                '--arch-color-primary' => '#171717',
                '--arch-color-primary-dark' => '#262626',
                '--arch-color-primary-contrast' => '#fafafa',
                '--arch-color-primary-muted' => '#f5f5f5',
                '--arch-color-surface' => '#ffffff',
                '--arch-color-surface-alt' => '#f5f5f5',
                '--arch-color-border' => '#e5e5e5',
                '--arch-color-text' => '#0a0a0a',
                '--arch-color-text-muted' => '#666666',
                '--arch-color-success' => '#15803d',
                '--arch-color-warning' => '#b45309',
                '--arch-color-danger' => '#b91c1c',
                '--arch-color-info' => '#1d4ed8',
                '--arch-focus-ring-color' => '#404040',
                '--arch-focus-ring-contrast' => '#ffffff',
                '--arch-color-tag-background' => '#f5f5f5',
                '--arch-color-primary-muted-background' => '#f5f5f5',
                '--arch-color-link-primary' => '#171717',
                '--arch-color-link-primary-hover' => '#404040',
                '--arch-color-secondary' => '#f5f5f5',
                '--arch-color-secondary-contrast' => '#171717',
                '--arch-color-secondary-muted' => '#f5f5f5',
                '--arch-color-secondary-text' => '#404040',
                '--arch-color-secondary-border' => '#e5e5e5',
            ],
            'dark' => [
                ...$shared,
                '--arch-color-primary' => '#e5e5e5',
                '--arch-color-primary-dark' => '#fafafa',
                '--arch-color-primary-contrast' => '#171717',
                '--arch-color-primary-muted' => '#262626',
                '--arch-color-surface' => '#0a0a0a',
                '--arch-color-surface-alt' => '#171717',
                '--arch-color-border' => '#2e2e2e',
                '--arch-color-text' => '#fafafa',
                '--arch-color-text-muted' => '#a3a3a3',
                // Lightened for use as text on dark surfaces; filled controls take the dark -contrast label instead of white.
                '--arch-color-success' => '#4ade80',
                '--arch-color-success-contrast' => '#052e16',
                '--arch-color-warning' => '#fbbf24',
                '--arch-color-warning-contrast' => '#1c1917',
                '--arch-color-danger' => '#f87171',
                '--arch-color-danger-contrast' => '#450a0a',
                '--arch-color-info' => '#60a5fa',
                '--arch-color-info-contrast' => '#172554',
                '--arch-color-surface-glass' => 'rgba(10, 10, 10, 0.88)',
                '--arch-focus-ring-color' => '#d4d4d4',
                '--arch-focus-ring-contrast' => '#0a0a0a',
                // Set in dark as well: the light values sit on :root and would otherwise beat the stylesheet's dark rules on <html class="dark">.
                '--arch-color-tag-background' => '#171717',
                '--arch-color-primary-muted-background' => '#262626',
                '--arch-color-link-primary' => '#e5e5e5',
                '--arch-color-link-primary-hover' => '#fafafa',
                '--arch-color-secondary' => '#262626',
                '--arch-color-secondary-contrast' => '#fafafa',
                '--arch-color-secondary-muted' => '#262626',
                '--arch-color-secondary-text' => '#d4d4d4',
                '--arch-color-secondary-border' => '#2e2e2e',
            ],
        ];
    }
}
