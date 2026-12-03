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
            'border-inline-start: 4px solid',
            'margin-inline-start: 0.125rem',
            'text-align: end',
            'inset-inline-end: 0.375rem',
            'padding-inline: 0.625rem 0.25rem',
            'margin-inline-start: 0.5rem',
            'inset-inline-start: calc(100% - 0.875rem - 1px)',
            'text-align: start',
            ':dir(rtl) .arch-group-toggle[aria-expanded="false"] .arch-group-chevron { transform: rotate(90deg); }',
            ':dir(rtl) .arch-toggle__switch[data-on="true"] .arch-toggle__thumb { transform: translateX(-1rem); }',
        ] as $rule) {
            $this->assertStringContainsString($rule, $css, $rule);
        }
    }
}
