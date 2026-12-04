<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Style;

use Entelechy\Architect\Tests\TestCase;

class RtlCssTest extends TestCase
{
    public function test_directional_component_layout_uses_logical_properties(): void
    {
        $css = file_get_contents(__DIR__.'/../../../resources/css/architect.css');
        $this->assertIsString($css);

        foreach ([
            'margin-inline-start: -0.5rem',
            'border-inline-end: none',
            'border-inline-end: 1px solid var(--arch-color-border)',
            'border-inline-start: 4px solid',
            'border-inline-start: 2px solid var(--arch-color-border)',
            'border-inline-start: 1px solid var(--arch-color-border)',
            'margin-inline-start: 0.125rem',
            'margin-inline-start: -0.125rem',
            'text-align: end',
            'inset-inline-end: 0.375rem',
            'padding-inline: 0.625rem 0.25rem',
            'margin-inline-start: 0.5rem',
            'inset-inline-start: calc(100% - 0.875rem - 1px)',
            'padding-inline-start: 1.5rem',
            'margin-inline-start: auto',
            'inset-inline: 0',
            'padding-inline: var(--arch-gap-sm)',
            'margin-inline: auto',
            'text-align: start',
            'text-align: end',
            'inset-inline-start: calc(var(--arch-popover-arrow, 50%) - 5px)',
            'border-inline-start: 3px solid var(--arch-cal-color)',
            'inset-inline-start: 0 !important',
            ':dir(rtl) .arch-group-toggle[aria-expanded="false"] .arch-group-chevron { transform: rotate(90deg); }',
            ':dir(rtl) .arch-toggle__switch[data-on="true"] .arch-toggle__thumb { transform: translateX(-1rem); }',
            ':dir(rtl) .arch-directional-icon { transform: scaleX(-1); }',
            ':dir(rtl) .arch-treeview__item[aria-expanded="false"] > .arch-treeview__row .arch-treeview__toggle i { transform: rotate(180deg); }',
            '@keyframes arch-progress-slide { 0% { margin-inline-start: -40%; } 100% { margin-inline-start: 100%; } }',
            '.arch-calendar__day:first-child { border-inline-start: 0; }',
            '.arch-toggle-buttons__item:last-child { border-inline-end: none; }',
        ] as $rule) {
            $this->assertStringContainsString($rule, $css, $rule);
        }
    }

    public function test_table_views_use_logical_alignment_and_compiled_utilities(): void
    {
        $tableViewPaths = array_merge(
            glob(__DIR__.'/../../../resources/views/table/*.blade.php') ?: [],
            glob(__DIR__.'/../../../resources/views/table/import-wizard/*.blade.php') ?: [],
            glob(__DIR__.'/../../../resources/views/table/partials/*.blade.php') ?: [],
        );

        foreach ($tableViewPaths as $path) {
            $view = file_get_contents($path);
            $this->assertIsString($view);
            $this->assertDoesNotMatchRegularExpression(
                '/\b(?:ml|mr|pl|pr)-(?:\d+|auto|px)\b|\b(?:left|right)-\d+\b|\btext-(?:left|right)\b/',
                $view,
                $path,
            );
        }

        $compiledCss = file_get_contents(__DIR__.'/../../../resources/dist/architect.css');
        $this->assertIsString($compiledCss);

        foreach ([
            '/\.end-0\{[^}]*inset-inline-end/',
            '/\.me-1\{[^}]*margin-inline-end/',
            '/\.ms-1\{[^}]*margin-inline-start/',
            '/\.pe-4\{[^}]*padding-inline-end/',
            '/\.ps-8\{[^}]*padding-inline-start/',
            '/\.pe-8\{[^}]*padding-inline-end/',
            '/\.start-0\{[^}]*inset-inline-start/',
            '/\.end-3\{[^}]*inset-inline-end/',
            '/\.border-s-2\{[^}]*border-inline-start-width/',
            '/\.border-e\{[^}]*border-inline-end-width/',
            '/\.text-start\{[^}]*text-align:start/',
            '/\.text-end\{[^}]*text-align:end/',
        ] as $rule) {
            $this->assertMatchesRegularExpression($rule, $compiledCss, $rule);
        }
    }

    public function test_directional_views_use_logical_alignment_and_spacing(): void
    {
        $viewPaths = [
            __DIR__.'/../../../resources/views/stats/engine.blade.php',
            __DIR__.'/../../../resources/views/stats/sections/table.blade.php',
            __DIR__.'/../../../resources/views/stats/sections/crosstab.blade.php',
            __DIR__.'/../../../resources/views/navigator/sidebar.blade.php',
            __DIR__.'/../../../resources/views/navigator/tabs.blade.php',
            __DIR__.'/../../../resources/views/navigator/dropdown.blade.php',
            __DIR__.'/../../../resources/views/toolbar/partials/search.blade.php',
            __DIR__.'/../../../resources/views/toolbar/partials/dropdown.blade.php',
            __DIR__.'/../../../resources/views/toolbar/partials/dropdown-radio-group.blade.php',
            __DIR__.'/../../../resources/views/toolbar/partials/dropdown-checkbox.blade.php',
            __DIR__.'/../../../resources/views/toolbar/partials/dropdown-action.blade.php',
            __DIR__.'/../../../resources/views/toolbar/partials/dropdown-toggle.blade.php',
            __DIR__.'/../../../resources/views/toolbar/partials/dropdown-submenu.blade.php',
            __DIR__.'/../../../resources/views/toolbar/partials/separator.blade.php',
            __DIR__.'/../../../resources/views/forms/fields/display.blade.php',
            __DIR__.'/../../../resources/views/forms/partials/otp-segmented.blade.php',
            __DIR__.'/../../../resources/views/forms/fields/sortable-list.blade.php',
            __DIR__.'/../../../resources/views/forms/fields/ranking.blade.php',
            __DIR__.'/../../../resources/views/components/field-wrapper.blade.php',
            __DIR__.'/../../../resources/views/supersearch/engine.blade.php',
            __DIR__.'/../../../resources/views/supersearch/partials/result.blade.php',
            __DIR__.'/../../../resources/views/interactive/calendar.blade.php',
        ];

        foreach ($viewPaths as $path) {
            $view = file_get_contents($path);
            $this->assertIsString($view);
            $this->assertDoesNotMatchRegularExpression(
                '/\b(?:ml|mr|pl|pr)-(?:\d+|auto|px)\b|\b(?:left|right)-\d+\b|\btext-(?:left|right)\b/',
                $view,
                $path,
            );
        }
    }

    public function test_calendar_and_form_inline_styles_use_logical_properties(): void
    {
        foreach ([
            __DIR__.'/../../../resources/views/interactive/calendar.blade.php',
            __DIR__.'/../../../resources/views/forms/partials/otp-segmented.blade.php',
            __DIR__.'/../../../resources/views/forms/fields/sortable-list.blade.php',
            __DIR__.'/../../../resources/views/forms/fields/ranking.blade.php',
        ] as $path) {
            $view = file_get_contents($path);
            $this->assertIsString($view);
            $this->assertDoesNotMatchRegularExpression(
                '/(?:margin|padding)-(?:left|right)|(?:^|;)\s*(?:left|right)\s*:/',
                $view,
                $path,
            );
        }
    }

    public function test_shared_component_styles_follow_logical_direction(): void
    {
        $css = file_get_contents(__DIR__.'/../../../resources/css/architect.css');
        $this->assertIsString($css);

        foreach ([
            '/\.arch-th, \.arch-table th \{[^}]*@apply [^}]*text-start/',
            '/\.arch-toggle-buttons__item \{[^}]*border-inline-end:/',
            '/\.arch-combobox-trigger \{[^}]*text-start/',
            '/\.arch-dropdown-item \{[^}]*text-start/',
            '/\.arch-module-tabs__context-item \{[^}]*text-start/',
            '/\.arch-dial-knob__pointer \{[^}]*inset-inline-start: 50%;[^}]*margin-inline-start:/',
            '/\.arch-query-builder__rows \{[^}]*ps-3; border-inline-start:/',
            '/\.arch-alert \{[^}]*border-inline-start:/',
            '/\.arch-calendar__day \{[^}]*border-inline-start:/',
            '/\.arch-calendar__colhead \{[^}]*border-inline-start:/',
            '/\.arch-calendar__col \{[^}]*border-inline-start:/',
        ] as $rule) {
            $this->assertMatchesRegularExpression($rule, $css, $rule);
        }
    }

    public function test_table_form_panel_uses_logical_end_and_rtl_aware_entry_motion(): void
    {
        $css = file_get_contents(__DIR__.'/../../../resources/css/architect.css');
        $view = file_get_contents(__DIR__.'/../../../resources/views/table/form-panel.blade.php');
        $compiledCss = file_get_contents(__DIR__.'/../../../resources/dist/architect.css');
        $this->assertIsString($css);
        $this->assertIsString($view);
        $this->assertIsString($compiledCss);

        $this->assertMatchesRegularExpression('/\.arch-panel--slide-over \{[^}]*inset-inline-end: 0;/', $css);
        $this->assertStringContainsString('.arch-panel-transition-offscreen { --tw-translate-x: 100%; }', $css);
        $this->assertStringContainsString(':dir(rtl) .arch-panel-transition-offscreen { --tw-translate-x: -100%; }', $css);
        $this->assertMatchesRegularExpression('/\.arch-panel--slide-over\{[^}]*inset-inline-end:0;/', $compiledCss);
        $this->assertStringContainsString('.arch-panel-transition-offscreen{--tw-translate-x:100%}', $compiledCss);
        $this->assertStringContainsString(':dir(rtl) .arch-panel-transition-offscreen{--tw-translate-x:-100%}', $compiledCss);
        $this->assertSame(2, substr_count($view, 'arch-panel-transition-offscreen'));
        $this->assertStringNotContainsString('translate-x-full', $view);
    }

    public function test_toolbar_toggle_thumb_moves_with_inline_direction(): void
    {
        $css = file_get_contents(__DIR__.'/../../../resources/css/architect.css');
        $view = file_get_contents(__DIR__.'/../../../resources/views/toolbar/partials/dropdown-toggle.blade.php');
        $compiledCss = file_get_contents(__DIR__.'/../../../resources/dist/architect.css');
        $this->assertIsString($css);
        $this->assertIsString($view);
        $this->assertIsString($compiledCss);

        $this->assertStringContainsString('.arch-toolbar-toggle-thumb--on { --tw-translate-x: 1rem; }', $css);
        $this->assertStringContainsString(':dir(rtl) .arch-toolbar-toggle-thumb--on { --tw-translate-x: -1rem; }', $css);
        $this->assertStringContainsString('.arch-toolbar-toggle-thumb--on{--tw-translate-x:1rem}', $compiledCss);
        $this->assertStringContainsString(':dir(rtl) .arch-toolbar-toggle-thumb--on{--tw-translate-x:-1rem}', $compiledCss);
        $this->assertStringContainsString("'arch-toolbar-toggle-thumb--on' => \$isOn", $view);
        $this->assertStringNotContainsString("'translate-x-4' => \$isOn", $view);
    }
}
