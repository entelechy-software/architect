<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Style;

use Entelechy\Architect\Support\Style\StyleProps;
use Illuminate\View\ViewException;

class SizingTest extends StyleTestCase
{
    /** @var array<string, string> */
    private const ATTRS = ['width' => 'data-arch-w', 'min-width' => 'data-arch-minw', 'max-width' => 'data-arch-maxw', 'height' => 'data-arch-h', 'min-height' => 'data-arch-minh', 'max-height' => 'data-arch-maxh'];

    public function test_width_height_and_the_limits_work_on_any_component(): void
    {
        $tag = $this->tag($this->render('<x-architect::card width="md" min-height="xs" max-width="full">x</x-architect::card>'), 'arch-card');

        $this->assertStringContainsString('data-arch-w="md"', $tag);
        $this->assertStringContainsString('data-arch-minh="xs"', $tag);
        $this->assertStringContainsString('data-arch-maxw="full"', $tag);
        $this->assertStringNotContainsString(' width=', $tag);
    }

    public function test_every_prop_and_token_renders_and_has_a_stylesheet_rule(): void
    {
        $css = (string) file_get_contents(__DIR__.'/../../../resources/css/architect.css');

        foreach (self::ATTRS as $prop => $attr) {
            $this->assertNotSame([], StyleProps::tokens($prop));

            foreach (StyleProps::tokens($prop) as $token) {
                $this->assertStringContainsString($attr.'="'.$token.'"', $this->tag($this->render('<x-architect::badge '.$prop.'="'.$token.'">x</x-architect::badge>'), 'arch-badge'), "{$prop}={$token}");
                $this->assertStringContainsString('['.$attr.'="'.$token.'"]', $css, "{$prop}={$token}");
            }
        }
    }

    public function test_the_scale(): void
    {
        $css = (string) file_get_contents(__DIR__.'/../../../resources/css/architect.css');

        foreach (['[data-arch-w="xs"][data-arch-w][data-arch-w] { width: 20rem; max-width: 100%; }', '[data-arch-w="5xl"][data-arch-w][data-arch-w] { width: 64rem; max-width: 100%; }', '[data-arch-w="1/3"][data-arch-w][data-arch-w] { width: 33.333333%; }', '[data-arch-w="screen"][data-arch-w][data-arch-w] { width: 100vw; }', '[data-arch-h="screen"][data-arch-h][data-arch-h] { height: 100vh; }', '[data-arch-maxw="none"][data-arch-maxw][data-arch-maxw] { max-width: none; }', '[data-arch-w="fit"][data-arch-w][data-arch-w] { width: fit-content; }'] as $rule) {
            $this->assertStringContainsString($rule, $css);
        }

        $this->assertContains('none', StyleProps::tokens('max-width'));
        $this->assertNotContains('none', StyleProps::tokens('width'));
        $this->assertNotContains('5xl', StyleProps::tokens('height'));
    }

    public function test_a_component_that_declares_width_keeps_it(): void
    {
        $slide = $this->render('<x-architect::slide-over name="s" width="lg">x</x-architect::slide-over>');
        $picture = $this->render('<x-architect::picture src="/a.png" alt="a" :width="320" :height="200" />');

        $this->assertStringContainsString('data-width="lg"', $slide);
        $this->assertStringNotContainsString('data-arch-w=', $slide);
        $this->assertStringNotContainsString('data-arch-w=', $picture);
        $this->assertStringNotContainsString('data-arch-h=', $picture);
        $this->assertStringContainsString('width="320"', $picture);
    }

    public function test_other_props_of_the_same_component_still_work_while_it_owns_width(): void
    {
        $html = $this->render('<x-architect::slide-over name="s" min-width="md" max-height="screen">x</x-architect::slide-over>');

        $this->assertStringContainsString('data-arch-minw="md"', $html);
        $this->assertStringContainsString('data-arch-maxh="screen"', $html);
    }

    public function test_it_combines_with_the_other_helpers(): void
    {
        $tag = $this->tag($this->render('<x-architect::callout width="2/3" margin-x="auto" padding="lg" radius="none" shadow="md">x</x-architect::callout>'), 'arch-callout');

        foreach (['data-arch-w="2/3"', 'data-arch-mx="auto"', 'data-arch-p="lg"', 'data-arch-radius="none"', 'data-arch-shadow="md"'] as $expected) {
            $this->assertStringContainsString($expected, $tag);
        }
    }

    public function test_bad_values_are_rejected_for_the_limits(): void
    {
        config(['app.debug' => false]);

        foreach (['320px', '20rem', 'calc(100% - 1px)', '50', 'huge', '1/5', 'full; color:red', '"><x>', ''] as $bad) {
            foreach (['min-width', 'max-height', 'min-height', 'max-width'] as $prop) {
                $tag = $this->tag($this->render('<x-architect::badge :'.$prop.'="$v">x</x-architect::badge>', ['v' => $bad]), 'arch-badge');

                $this->assertStringNotContainsString('data-arch-', $tag, "{$prop}={$bad}");
                $this->assertStringNotContainsString('<x>', $tag);
            }
        }

        $this->assertStringNotContainsString('data-arch-minw=', $this->tag($this->render('<x-architect::badge min-width="none">x</x-architect::badge>'), 'arch-badge'), 'min-width has no "none"');
        $this->assertStringNotContainsString('data-arch-minh=', $this->tag($this->render('<x-architect::badge min-height="4xl">x</x-architect::badge>'), 'arch-badge'));
    }

    public function test_width_and_height_are_real_html_attributes_so_other_values_pass_through_untouched(): void
    {
        foreach ([true, false] as $debug) {
            config(['app.debug' => $debug]);

            $tag = $this->tag($this->render('<x-architect::badge width="320" height="24px">x</x-architect::badge>'), 'arch-badge');

            $this->assertStringContainsString('width="320"', $tag);
            $this->assertStringContainsString('height="24px"', $tag);
            $this->assertStringNotContainsString('data-arch-', $tag);
        }

        $mixed = $this->tag($this->render('<x-architect::badge width="md" height="30">x</x-architect::badge>'), 'arch-badge');
        $this->assertStringContainsString('data-arch-w="md"', $mixed);
        $this->assertStringContainsString('height="30"', $mixed);
        $this->assertStringNotContainsString(' width=', $mixed);
    }

    public function test_a_bad_value_is_loud_in_debug(): void
    {
        config(['app.debug' => true]);

        $this->expectException(ViewException::class);
        $this->expectExceptionMessage("'320px' is not a valid value for the max-width prop");

        $this->render('<x-architect::badge max-width="320px">x</x-architect::badge>');
    }
}
