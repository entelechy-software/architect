<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Style;

use Entelechy\Architect\Support\Style\StyleProps;
use Illuminate\View\ViewException;

class ResponsiveTest extends StyleTestCase
{
    /** @return array<string, array<string, string>> the decoded data-arch-responsive attribute of a tag */
    private function overrides(string $tag): array
    {
        $this->assertSame(1, preg_match('/data-arch-responsive="([^"]*)"/', $tag, $m), $tag);

        return json_decode(html_entity_decode($m[1]), true, 8, JSON_THROW_ON_ERROR);
    }

    public function test_the_proposed_example_works(): void
    {
        $tag = $this->tag($this->render('<x-architect::button size="sm" size:lg="md">Save</x-architect::button>'), 'arch-button');

        $this->assertStringContainsString('data-size="sm"', $tag);
        $this->assertSame(['data-size' => ['lg' => 'md']], $this->overrides($tag));
        $this->assertStringNotContainsString('size:lg', $tag);
    }

    public function test_several_breakpoints_and_props_are_gathered_into_one_attribute(): void
    {
        $tag = $this->tag($this->render('<x-architect::badge size:md="md" size:xl="lg" color:lg="danger" size:2xl="lg">x</x-architect::badge>'), 'arch-badge');

        $this->assertSame(['data-size' => ['md' => 'md', 'xl' => 'lg', '2xl' => 'lg'], 'data-color' => ['lg' => 'danger']], $this->overrides($tag));
        $this->assertSame(1, substr_count($tag, 'data-arch-responsive='));
    }

    public function test_style_helper_props_can_change_at_a_breakpoint_and_are_checked_like_the_base_value(): void
    {
        $tag = $this->tag($this->render('<x-architect::card padding-x="sm" padding-x:lg="xl" width:md="1/2" background:xl="surface-alt" shadow:lg="lg">x</x-architect::card>'), 'arch-card');

        $this->assertStringContainsString('data-arch-px="sm"', $tag);
        $this->assertSame([
            'data-arch-px' => ['lg' => 'xl'],
            'data-arch-w' => ['md' => '1/2'],
            'data-arch-bg' => ['xl' => 'surface-alt'],
            'data-arch-shadow' => ['lg' => 'lg'],
        ], $this->overrides($tag));
    }

    public function test_a_bound_value_works(): void
    {
        $tag = $this->tag($this->render('<x-architect::badge :size:lg="$s">x</x-architect::badge>', ['s' => 'lg']), 'arch-badge');

        $this->assertSame(['data-size' => ['lg' => 'lg']], $this->overrides($tag));
    }

    public function test_bad_helper_values_and_bad_words_are_dropped(): void
    {
        config(['app.debug' => false]);

        foreach (['padding:lg' => '12px', 'radius:md' => 'huge', 'size:lg' => 'a b', 'size:xl' => 'x"><script>', 'color:md' => '', 'variant:md' => 'a;b'] as $key => $bad) {
            $tag = $this->tag($this->render('<x-architect::card :'.$key.'="$v">x</x-architect::card>', ['v' => $bad]), 'arch-card');

            $this->assertStringNotContainsString('data-arch-responsive', $tag, "{$key}={$bad}");
            $this->assertStringNotContainsString('<script>', $tag);
        }
    }

    public function test_a_bad_value_is_loud_in_debug(): void
    {
        config(['app.debug' => true]);

        $this->expectException(ViewException::class);
        $this->expectExceptionMessage("'12px' is not a valid value for the padding:lg prop");

        $this->render('<x-architect::card padding:lg="12px">x</x-architect::card>');
    }

    public function test_only_real_breakpoints_count(): void
    {
        $tag = $this->tag($this->render('<x-architect::badge size:xs="md" size:3xl="md" size:desktop="md" x-on:click="go()" wire:click="go">x</x-architect::badge>'), 'arch-badge');

        $this->assertStringNotContainsString('data-arch-responsive', $tag);
        $this->assertStringContainsString('x-on:click="go()"', $tag);
        $this->assertStringContainsString('wire:click="go"', $tag);
    }

    public function test_hide_on_and_show_on_name_screens(): void
    {
        $hide = $this->tag($this->render('<x-architect::card hide-on="mobile">x</x-architect::card>'), 'arch-card');
        $show = $this->tag($this->render('<x-architect::card show-on="tablet, desktop">x</x-architect::card>'), 'arch-card');
        $both = $this->tag($this->render('<x-architect::card hide-on="desktop mobile">x</x-architect::card>'), 'arch-card');

        $this->assertStringContainsString('data-arch-hide="mobile"', $hide);
        $this->assertStringContainsString('data-arch-show="tablet desktop"', $show);
        $this->assertStringContainsString('data-arch-hide="mobile desktop"', $both, 'canonical order');
        $this->assertStringNotContainsString('hide-on=', $hide);
    }

    public function test_hide_on_rejects_unknown_screens(): void
    {
        config(['app.debug' => false]);

        foreach (['phone', 'mobile phone', '', 'mobile;x', '"><x>'] as $bad) {
            $this->assertStringNotContainsString('data-arch-hide', $this->tag($this->render('<x-architect::card :hide-on="$v">x</x-architect::card>', ['v' => $bad]), 'arch-card'), $bad);
        }
    }

    public function test_non_month_calendar_grid_has_narrow_screen_overflow(): void
    {
        $css = (string) file_get_contents(__DIR__.'/../../../resources/css/architect.css');

        $this->assertStringContainsString('.arch-calendar__scroll { overflow-x: auto; max-width: 100%; }', $css);
        $this->assertStringContainsString('@media (max-width: 48rem)', $css);
        $this->assertStringContainsString('minmax(8rem, 1fr)', $css);
    }

    public function test_the_stylesheet_has_the_screen_rules(): void
    {
        $css = (string) file_get_contents(__DIR__.'/../../../resources/css/architect.css');

        $this->assertSame(['mobile', 'tablet', 'desktop'], StyleProps::DEVICES);
        $this->assertSame(['sm', 'md', 'lg', 'xl', '2xl'], StyleProps::BREAKPOINTS);

        foreach (['(max-width: 767.98px)', '(min-width: 768px) and (max-width: 1023.98px)', '(min-width: 1024px)'] as $query) {
            $this->assertStringContainsString('@media '.$query, $css);
        }

        foreach (StyleProps::DEVICES as $device) {
            $this->assertStringContainsString('[data-arch-hide~="'.$device.'"]', $css);
            $this->assertStringContainsString('[data-arch-show]:not([data-arch-show~="'.$device.'"])', $css);
        }
    }

    public function test_it_composes_with_visible_and_the_other_helpers(): void
    {
        $html = $this->render('<x-architect::badge :visible="false" size:lg="lg">x</x-architect::badge><x-architect::badge hide-on="mobile" size:lg="lg" margin="sm">y</x-architect::badge>');

        $this->assertStringNotContainsString('>x<', str_replace(["\n", ' '], '', $html));
        $tag = $this->tag($html, 'arch-badge');
        $this->assertStringContainsString('data-arch-hide="mobile"', $tag);
        $this->assertStringContainsString('data-arch-m="sm"', $tag);
        $this->assertSame(['data-size' => ['lg' => 'lg']], $this->overrides($tag));
    }
}
