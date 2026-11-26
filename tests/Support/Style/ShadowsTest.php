<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Style;

use Entelechy\Architect\Support\Style\StyleProps;
use Illuminate\View\ViewException;

class ShadowsTest extends StyleTestCase
{
    public function test_the_proposed_example_works(): void
    {
        $tag = $this->tag($this->render('<x-architect::card shadow="lg">x</x-architect::card>'), 'arch-card');

        $this->assertStringContainsString('data-arch-shadow="lg"', $tag);
        $this->assertStringNotContainsString(' shadow=', $tag);
    }

    public function test_every_level_renders_and_has_a_rule(): void
    {
        $css = (string) file_get_contents(__DIR__.'/../../../resources/css/architect.css');

        $this->assertSame(['none', 'sm', 'md', 'lg'], StyleProps::tokens('shadow'));

        foreach (StyleProps::tokens('shadow') as $level) {
            $this->assertStringContainsString('data-arch-shadow="'.$level.'"', $this->tag($this->render('<x-architect::badge shadow="'.$level.'">x</x-architect::badge>'), 'arch-badge'));
            $this->assertStringContainsString('[data-arch-shadow="'.$level.'"]', $css);
        }
    }

    public function test_a_focused_element_keeps_the_focus_ring_halo(): void
    {
        $css = (string) file_get_contents(__DIR__.'/../../../resources/css/architect.css');

        foreach (['sm', 'md', 'lg'] as $level) {
            $this->assertMatchesRegularExpression('/\[data-arch-shadow="'.$level.'"\]\[data-arch-shadow\]\[data-arch-shadow\]\[data-arch-shadow\]:focus-visible \{ box-shadow: 0 0 0 max\(var\(--arch-focus-ring-offset\), 0px\) var\(--arch-focus-ring-contrast\), var\(--arch-shadow-'.$level.'\); \}/', $css);
        }
    }

    public function test_the_cards_old_boolean_shadow_prop_still_works(): void
    {
        $off = $this->tag($this->render('<x-architect::card :shadow="false">x</x-architect::card>'), 'arch-card');
        $offString = $this->tag($this->render('<x-architect::card shadow="false">x</x-architect::card>'), 'arch-card');
        $on = $this->tag($this->render('<x-architect::card :shadow="true">x</x-architect::card>'), 'arch-card');
        $onString = $this->tag($this->render('<x-architect::card shadow="true">x</x-architect::card>'), 'arch-card');
        $default = $this->tag($this->render('<x-architect::card>x</x-architect::card>'), 'arch-card');

        $this->assertStringContainsString('data-arch-shadow="none"', $off);
        $this->assertStringContainsString('data-arch-shadow="none"', $offString);
        $this->assertStringNotContainsString('data-arch-shadow', $on, 'true keeps the card\'s own elevation');
        $this->assertStringNotContainsString('data-arch-shadow', $onString);
        $this->assertStringNotContainsString('data-arch-shadow', $default);
        $this->assertStringNotContainsString('data-shadow', $off);
    }

    public function test_it_works_on_a_class_backed_component_and_next_to_other_helpers(): void
    {
        $tag = $this->tag($this->render('<x-architect::button shadow="md" radius="full" background="surface">Go</x-architect::button>'), 'arch-button');

        foreach (['data-arch-shadow="md"', 'data-arch-radius="full"', 'data-arch-bg="surface"', 'data-color="primary"'] as $expected) {
            $this->assertStringContainsString($expected, $tag);
        }
    }

    public function test_bad_values_are_rejected(): void
    {
        config(['app.debug' => false]);

        foreach (['xl', '0 0 5px red', 'lg; color:red', 'url(x)', '1'] as $bad) {
            $this->assertStringNotContainsString('data-arch-shadow', $this->tag($this->render('<x-architect::card :shadow="$v">x</x-architect::card>', ['v' => $bad]), 'arch-card'), $bad);
        }
    }

    public function test_a_bad_value_is_loud_in_debug(): void
    {
        config(['app.debug' => true]);

        $this->expectException(ViewException::class);
        $this->expectExceptionMessage("'xl' is not a valid value for the shadow prop");

        $this->render('<x-architect::card shadow="xl">x</x-architect::card>');
    }
}
