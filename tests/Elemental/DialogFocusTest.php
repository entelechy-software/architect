<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use DOMDocument;
use DOMXPath;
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
            foreach (['x-data="architectDialog(true, false)"', 'role="dialog"', 'tabindex="-1"', ':aria-labelledby=', 'architect:'.$component.':open:example', 'architect:'.$component.':close:example', '@keydown.escape.stop="open = false"', 'arch-button'] as $expected) {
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
            $this->assertStringContainsString('x-data="architectDialog(false, false)"', $fallback);
            $this->assertStringNotContainsString('@keydown.escape.stop', $fallback);
        }
    }

    public function test_native_modal_is_opt_in_and_respects_dismissal_options(): void
    {
        foreach (['modal', 'slide-over'] as $component) {
            $html = Blade::render('<x-dynamic-component :component="\'architect::\'.$component" :modal="true" :escape-dismissable="true">Body</x-dynamic-component>', ['component' => $component]);
            $this->assertStringContainsString('<dialog class=', $html);
            $this->assertStringContainsString('architectDialog(false, true)', $html);
            $this->assertStringContainsString('@cancel.prevent="open = false"', $html);
            $this->assertStringContainsString('@click="backdrop($event)"', $html);
            $locked = Blade::render('<x-dynamic-component :component="\'architect::\'.$component" :modal="true" :dismissable="false" :escape-dismissable="true" />', ['component' => $component]);
            $this->assertStringContainsString('@cancel.prevent=""', $locked);
            $this->assertStringNotContainsString('@click="backdrop($event)"', $locked);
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

    public function test_slide_over_body_and_footer_remain_inside_the_panel_in_both_modes(): void
    {
        foreach ([false, true] as $modal) {
            $html = Blade::render(<<<'BLADE'
                <x-architect::slide-over :modal="$modal">
                    <x-slot:title>Title</x-slot:title>
                    <button id="body-action">Body action</button>
                    <x-slot:footer><button id="footer-action">Footer action</button></x-slot:footer>
                </x-architect::slide-over>
            BLADE, ['modal' => $modal]);

            $document = new DOMDocument;
            $previous = libxml_use_internal_errors(true);
            try {
                $this->assertTrue($document->loadHTML($html));
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }

            $xpath = new DOMXPath($document);
            $panel = $modal ? 'dialog' : 'div';
            $this->assertSame(1, $xpath->query("//{$panel}[contains(concat(' ', normalize-space(@class), ' '), ' arch-slide-over ')]//*[@id='body-action']")->length);
            $this->assertSame(1, $xpath->query("//{$panel}[contains(concat(' ', normalize-space(@class), ' '), ' arch-slide-over ')]//*[@id='footer-action']")->length);
            $this->assertSame(1, $xpath->query("//{$panel}[contains(concat(' ', normalize-space(@class), ' '), ' arch-slide-over ')]/div[contains(concat(' ', normalize-space(@class), ' '), ' arch-slide-over-header ')]")->length);
        }
    }
}
