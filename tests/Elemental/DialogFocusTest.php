<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;

class DialogFocusTest extends TestCase
{
    public function test_dialogs_expose_names_focus_targets_and_existing_events(): void
    {
        foreach (['modal', 'slide-over'] as $component) {
            $html = Blade::render(<<<'BLADE'
                <x-dynamic-component :component="'architect::'.$component" name="example" :manage-focus="true" :escape-dismissable="true">
                    <x-slot:title>Example</x-slot:title>
                    <x-architect::button>Close</x-architect::button>
                </x-dynamic-component>
            BLADE, ['component' => $component]);
            foreach (['x-data="architectDialog(true)"', 'role="dialog"', 'tabindex="-1"', ':aria-labelledby=', 'architect:'.$component.':open:example', 'architect:'.$component.':close:example', '@keydown.escape.stop="open = false"', 'arch-button'] as $expected) {
                $this->assertStringContainsString($expected, $html);
            }
        }
    }

    public function test_explicit_and_fallback_names_and_locked_escape(): void
    {
        foreach (['modal', 'slide-over'] as $component) {
            $html = Blade::render('<x-dynamic-component :component="\'architect::\'.$component" :dismissable="false" :escape-dismissable="true" aria-label="Custom">Body</x-dynamic-component>', ['component' => $component]);
            $this->assertStringContainsString('aria-label="Custom"', $html);
            $this->assertStringNotContainsString(':aria-labelledby=', $html);
            $this->assertStringContainsString('@keydown.escape.stop=""', $html);
            $fallback = Blade::render('<x-dynamic-component :component="\'architect::\'.$component" />', ['component' => $component]);
            $this->assertStringContainsString('aria-label="Dialog"', $fallback);
            $this->assertStringContainsString('x-data="architectDialog(false)"', $fallback);
            $this->assertStringNotContainsString('@keydown.escape.stop', $fallback);
        }
    }

    public function test_slide_over_logical_positions_are_forwarded_without_changing_the_default(): void
    {
        foreach (['start', 'end', 'left', 'right'] as $position) {
            $html = Blade::render('<x-architect::slide-over :position="$position" />', ['position' => $position]);
            $this->assertStringContainsString('data-position="'.$position.'"', $html);
        }

        $this->assertStringContainsString('data-position="right"', Blade::render('<x-architect::slide-over />'));
    }
}
