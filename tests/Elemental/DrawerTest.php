<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class DrawerTest extends TestCase
{
    public function test_it_is_a_native_modal_with_a_slider_grip_when_there_are_several_snaps(): void
    {
        $html = Blade::render('<x-architect::drawer name="filters" title="Filters" :snaps="[0.4, 1]" size="60dvh">Body</x-architect::drawer>');

        $this->assertStringContainsString('x-data="architectDrawer(', $html);
        $this->assertStringContainsString('<dialog class="arch-drawer" data-direction="bottom"', $html);
        $this->assertStringContainsString('x-on:architect:drawer:open:filters.window="show($event)"', $html);
        $this->assertStringContainsString('role="slider" tabindex="0" aria-label="Drawer size"', $html);
        $this->assertStringContainsString('x-on:keydown="handleKey($event)"', $html);
        $this->assertStringContainsString('--arch-drawer-size: 60dvh', $html);
        $this->assertStringContainsString('aria-label="Close"', $html);
        $this->assertStringContainsString('@keydown.escape.stop.prevent="open = false"', $html);
        $this->assertStringContainsString('@click="backdrop($event)"', $html);
    }

    public function test_a_single_snap_has_a_decorative_grip_and_a_locked_drawer_ignores_outside_clicks_and_escape(): void
    {
        $single = Blade::render('<x-architect::drawer name="a" title="T">B</x-architect::drawer>');
        $this->assertStringContainsString('class="arch-drawer__grip" aria-hidden="true"', $single);
        $this->assertStringNotContainsString('role="slider"', $single);

        $locked = Blade::render('<x-architect::drawer name="a" title="T" :dismissable="false">B</x-architect::drawer>');
        $this->assertStringNotContainsString('backdrop($event)', $locked);
        $this->assertStringContainsString('@keydown.escape.stop.prevent=""', $locked);

        $side = Blade::render('<x-architect::drawer name="a" title="T" direction="end">B</x-architect::drawer>');
        $this->assertStringContainsString('data-direction="end"', $side);
        $this->assertStringNotContainsString('arch-drawer__grip', $side);
    }

    public function test_invalid_options_fail_explicitly(): void
    {
        foreach ([
            '<x-architect::drawer name="a" title="T" :snaps="[0.5]" />',
            '<x-architect::drawer name="a" title="T" :snaps="[1, 0.5]" />',
            '<x-architect::drawer name="a" title="T" :snaps="[0, 1]" />',
            '<x-architect::drawer name="a" title="T" :snaps="[]" />',
            '<x-architect::drawer name="a" title="T" :initial="2" />',
            '<x-architect::drawer name="a" title="T" direction="left" />',
            '<x-architect::drawer name="a" title="T" size="1;color:red" />',
            '<x-architect::drawer name="a b" title="T" />',
            '<x-architect::drawer name="a" title="" />',
        ] as $template) {
            try {
                Blade::render($template);
                $this->fail("Expected failure: {$template}");
            } catch (ViewException $exception) {
                $cause = $exception;
                while ($cause->getPrevious() !== null) {
                    $cause = $cause->getPrevious();
                }
                $this->assertInstanceOf(InvalidArgumentException::class, $cause, $template);
            }
        }
    }
}
