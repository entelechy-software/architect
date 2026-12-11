<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Style;

use Entelechy\Architect\Support\Style\ColorName;
use Illuminate\View\ViewException;

class ColoredLinksTest extends StyleTestCase
{
    private const COLORS = ['primary', 'secondary', 'success', 'warning', 'danger', 'info', 'gray'];

    public function test_the_proposed_example_works(): void
    {
        $tag = $this->tag($this->render('<x-architect::link href="/account/delete" color="danger">Delete my account</x-architect::link>'), 'arch-link');

        $this->assertStringContainsString('href="/account/delete"', $tag);
        $this->assertStringContainsString('data-color="danger"', $tag);
    }

    public function test_a_link_without_color_is_unchanged(): void
    {
        $tag = $this->tag($this->render('<x-architect::link href="/x">Plain</x-architect::link>'), 'arch-link');

        $this->assertStringNotContainsString('data-color', $tag);
        $this->assertStringNotContainsString('data-underline', $tag);
        $this->assertStringContainsString('class="arch-link"', $tag);
    }

    public function test_every_colour_renders_and_uses_appearance_specific_tokens(): void
    {
        $css = (string) file_get_contents(__DIR__.'/../../../resources/css/architect.css');
        $this->assertSame(1, preg_match('/:is\(\.dark, \[data-theme="dark"\]\) \{([^}]*)\}/', $css, $dark));

        foreach (self::COLORS as $color) {
            $this->assertStringContainsString('data-color="'.$color.'"', $this->tag($this->render('<x-architect::link color="'.$color.'">x</x-architect::link>'), 'arch-link'));
            $token = in_array($color, ['secondary', 'gray'], true) ? '--arch-color-text-muted' : '--arch-color-link-'.$color;
            $hoverToken = in_array($color, ['secondary', 'gray'], true)
                ? '--arch-color-text'
                : '--arch-color-link-'.$color.'-hover';
            $this->assertMatchesRegularExpression('/\.arch-link\[data-color="'.$color.'"\] \{ color: var\('.preg_quote($token, '/').'\); \}/', $css, $color);
            $this->assertMatchesRegularExpression('/\.arch-link\[data-color="'.$color.'"\]:hover \{ color: var\('.preg_quote($hoverToken, '/').'\); \}/', $css, $color);
            $this->assertStringContainsString($token.':', $dark[1], $color.' dark token');
            $this->assertStringContainsString($hoverToken.':', $dark[1], $color.' dark hover token');
        }
    }

    public function test_the_colour_aliases_work(): void
    {
        foreach (['green' => 'success', 'red' => 'danger', 'yellow' => 'warning', 'blue' => 'info', 'RED' => 'danger', ' Blue ' => 'info'] as $alias => $canonical) {
            $this->assertStringContainsString('data-color="'.$canonical.'"', $this->tag($this->render('<x-architect::link :color="$c">x</x-architect::link>', ['c' => $alias]), 'arch-link'), $alias);
        }

        $this->assertSame('danger', ColorName::resolve('red', self::COLORS, 'x'));
        $this->assertNull(ColorName::resolve(null, self::COLORS, 'x'));
        $this->assertNull(ColorName::resolve('', self::COLORS, 'x'));
    }

    public function test_underline_modes(): void
    {
        foreach (['always', 'hover', 'none'] as $mode) {
            $this->assertStringContainsString('data-underline="'.$mode.'"', $this->tag($this->render('<x-architect::link underline="'.$mode.'">x</x-architect::link>'), 'arch-link'));
        }
    }

    public function test_bad_values_are_ignored_in_production(): void
    {
        config(['app.debug' => false]);

        foreach (['purple', '#f00', 'danger; color: red', '"><script>', 'sky'] as $bad) {
            $html = $this->render('<x-architect::link :color="$c" :underline="$c">x</x-architect::link>', ['c' => $bad]);

            $this->assertStringNotContainsString('data-color', $html, $bad);
            $this->assertStringNotContainsString('data-underline', $html, $bad);
            $this->assertStringNotContainsString('<script>', $html);
        }
    }

    public function test_a_bad_colour_is_loud_in_debug(): void
    {
        config(['app.debug' => true]);

        $this->expectException(ViewException::class);
        $this->expectExceptionMessage("'purple' is not a valid color for link");

        $this->render('<x-architect::link color="purple">x</x-architect::link>');
    }

    public function test_a_bad_underline_is_loud_in_debug(): void
    {
        config(['app.debug' => true]);

        $this->expectException(ViewException::class);
        $this->expectExceptionMessage("'wavy' is not a valid underline for link");

        $this->render('<x-architect::link underline="wavy">x</x-architect::link>');
    }

    public function test_it_keeps_the_links_other_features_and_works_with_the_helpers(): void
    {
        $html = $this->render('<x-architect::link href="https://example.com" external icon="fas fa-user" color="info" class="mine" id="l" margin-x="sm" size:lg="x" visible="true">Go</x-architect::link>');
        $tag = $this->tag($html, 'arch-link');

        $this->assertStringContainsString('class="arch-link mine"', $tag);
        $this->assertStringContainsString('target="_blank"', $tag);
        $this->assertStringContainsString('rel="noopener noreferrer"', $tag);
        $this->assertStringContainsString('id="l"', $tag);
        $this->assertStringContainsString('data-arch-m', $tag);
        $this->assertStringContainsString('fa-user', $html);
        $this->assertStringContainsString('fa-external-link', $html);
        $this->assertSame('', trim($this->render('<x-architect::link color="danger" :visible="false">gone</x-architect::link>')));
    }

    public function test_link_slots_can_compose_other_architect_components(): void
    {
        $html = $this->render('<x-architect::link href="/"><x-architect::text tag="strong" weight="bold">Architect Playground</x-architect::text></x-architect::link>');

        self::assertMatchesRegularExpression('/<strong\s+class="arch-text"/', $html);
        self::assertStringContainsString('>Architect Playground</strong>', $html);
        self::assertStringNotContainsString('&lt;strong', $html);
    }

    public function test_the_colour_can_change_at_a_breakpoint(): void
    {
        $tag = $this->tag($this->render('<x-architect::link color="info" color:lg="danger">x</x-architect::link>'), 'arch-link');

        $this->assertStringContainsString('data-color="info"', $tag);
        $this->assertStringContainsString('&quot;data-color&quot;:{&quot;lg&quot;:&quot;danger&quot;}', $tag);
    }

    public function test_the_href_is_escaped(): void
    {
        $html = $this->render('<x-architect::link :href="$h" color="danger">x</x-architect::link>', ['h' => '/a?b=1&c="><script>alert(1)</script>']);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }
}
