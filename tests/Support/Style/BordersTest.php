<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Style;

use Entelechy\Architect\Support\Style\StyleProps;
use Illuminate\View\ViewException;

class BordersTest extends StyleTestCase
{
    public function test_the_proposed_example_works(): void
    {
        $tag = $this->tag($this->render('<x-architect::card border="dashed" radius="lg">x</x-architect::card>'), 'arch-card');

        $this->assertStringContainsString('data-arch-border="dashed"', $tag);
        $this->assertStringContainsString('data-arch-radius="lg"', $tag);
        $this->assertStringNotContainsString(' border=', $tag);
        $this->assertStringNotContainsString(' radius=', $tag);
    }

    public function test_every_token_of_every_border_prop_renders_and_has_a_stylesheet_rule(): void
    {
        $css = (string) file_get_contents(__DIR__.'/../../../resources/css/architect.css');
        $attrs = ['border' => 'data-arch-border', 'border-color' => 'data-arch-border-color', 'border-width' => 'data-arch-border-width', 'radius' => 'data-arch-radius'];

        foreach ($attrs as $prop => $attr) {
            $this->assertNotSame([], StyleProps::tokens($prop));

            foreach (StyleProps::tokens($prop) as $token) {
                $tag = $this->tag($this->render('<x-architect::badge '.$prop.'="'.$token.'">x</x-architect::badge>'), 'arch-badge');

                $this->assertStringContainsString($attr.'="'.$token.'"', $tag, "{$prop}={$token}");
                $this->assertStringContainsString('['.$attr.'="'.$token.'"]', $css, "{$prop}={$token}");
            }
        }
    }

    public function test_a_bare_border_prop_is_a_solid_border(): void
    {
        $this->assertStringContainsString('data-arch-border="solid"', $this->tag($this->render('<x-architect::card border>x</x-architect::card>'), 'arch-card'));
        $this->assertStringContainsString('data-arch-border="solid"', $this->tag($this->render('<x-architect::card :border="true">x</x-architect::card>'), 'arch-card'));
    }

    public function test_a_width_may_be_a_number(): void
    {
        $this->assertStringContainsString('data-arch-border-width="2"', $this->tag($this->render('<x-architect::card :border-width="2">x</x-architect::card>'), 'arch-card'));
        $this->assertStringContainsString('data-arch-border-width="4"', $this->tag($this->render('<x-architect::card border-width="4">x</x-architect::card>'), 'arch-card'));
    }

    public function test_the_helpers_combine_with_each_other_and_with_background(): void
    {
        $tag = $this->tag($this->render('<x-architect::callout border="dotted" border-color="danger" border-width="2" radius="full" background="surface">x</x-architect::callout>'), 'arch-callout');

        foreach (['data-arch-border="dotted"', 'data-arch-border-color="danger"', 'data-arch-border-width="2"', 'data-arch-radius="full"', 'data-arch-bg="surface"', 'data-type="info"'] as $expected) {
            $this->assertStringContainsString($expected, $tag);
        }
    }

    public function test_camel_case_names_work_too(): void
    {
        $this->assertStringContainsString('data-arch-border-color="primary"', $this->tag($this->render('<x-architect::card borderColor="primary">x</x-architect::card>'), 'arch-card'));
    }

    public function test_it_works_on_a_class_backed_component(): void
    {
        $tag = $this->tag($this->render('<x-architect::button border="dashed" radius="none">Go</x-architect::button>'), 'arch-button');

        $this->assertStringContainsString('data-arch-border="dashed"', $tag);
        $this->assertStringContainsString('data-arch-radius="none"', $tag);
    }

    public function test_bad_values_are_rejected(): void
    {
        config(['app.debug' => false]);

        foreach ([['border', 'double; color:red'], ['border', 'url(x)'], ['border-color', '#f00'], ['border-color', 'red'], ['border-width', '3'], ['border-width', '1px'], ['radius', '9999px'], ['radius', 'xl'], ['radius', '"><x>']] as [$prop, $bad]) {
            $tag = $this->tag($this->render('<x-architect::card :'.$prop.'="$v">x</x-architect::card>', ['v' => $bad]), 'arch-card');

            $this->assertStringNotContainsString('data-arch-', $tag, "{$prop}={$bad}");
            $this->assertStringNotContainsString('<x>', $tag);
        }
    }

    public function test_a_bad_value_is_loud_in_debug(): void
    {
        config(['app.debug' => true]);

        $this->expectException(ViewException::class);
        $this->expectExceptionMessage("'xl' is not a valid value for the radius prop");

        $this->render('<x-architect::card radius="xl">x</x-architect::card>');
    }

    public function test_a_valid_prop_is_kept_when_a_neighbour_is_bad(): void
    {
        config(['app.debug' => false]);
        $tag = $this->tag($this->render('<x-architect::card border="dashed" radius="huge">x</x-architect::card>'), 'arch-card');

        $this->assertStringContainsString('data-arch-border="dashed"', $tag);
        $this->assertStringNotContainsString('data-arch-radius', $tag);
    }
}
