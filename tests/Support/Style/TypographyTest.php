<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Style;

use Entelechy\Architect\View\Components\Text;
use Illuminate\View\ViewException;

class TypographyTest extends StyleTestCase
{
    public function test_the_proposed_example_works(): void
    {
        $html = $this->render('<x-architect::text size="lg" weight="semibold">Section heading</x-architect::text>');

        $this->assertMatchesRegularExpression('/^<p\b[^>]*class="arch-text"[^>]*data-size="lg"[^>]*data-weight="semibold"[^>]*>Section heading<\/p>$/s', trim($html));
    }

    public function test_every_value_renders_and_has_a_stylesheet_rule(): void
    {
        $css = (string) file_get_contents(__DIR__.'/../../../resources/css/architect.css');

        foreach (['size' => Text::SIZES, 'weight' => Text::WEIGHTS, 'leading' => Text::LEADINGS, 'color' => Text::COLORS, 'align' => Text::ALIGNS, 'transform' => Text::TRANSFORMS] as $prop => $values) {
            foreach ($values as $value) {
                $tag = $this->tag($this->render('<x-architect::text '.$prop.'="'.$value.'">x</x-architect::text>'), 'arch-text');

                $this->assertStringContainsString('data-'.$prop.'="'.$value.'"', $tag, "{$prop}={$value}");
                $this->assertStringContainsString('.arch-text[data-'.$prop.'="'.$value.'"]', $css, "{$prop}={$value}");
            }
        }

        foreach (['truncate', 'mono', 'italic'] as $flag) {
            $this->assertStringContainsString('data-'.$flag.'="true"', $this->tag($this->render('<x-architect::text '.$flag.'>x</x-architect::text>'), 'arch-text'));
            $this->assertStringContainsString('.arch-text[data-'.$flag.'="true"]', $css);
        }
    }

    public function test_the_scale_is_the_existing_tokens(): void
    {
        $css = (string) file_get_contents(__DIR__.'/../../../resources/css/architect.css');

        $this->assertStringContainsString('.arch-text[data-size="2xl"] { font-size: var(--arch-font-size-2xl); }', $css);
        $this->assertStringContainsString('.arch-text[data-weight="semibold"] { font-weight: var(--arch-font-weight-semibold); }', $css);
        $this->assertStringContainsString('.arch-text[data-leading="loose"] { line-height: var(--arch-line-height-loose); }', $css);
        $this->assertStringContainsString('.arch-text[data-color="muted"] { color: var(--arch-color-text-muted); }', $css);
    }

    public function test_props_that_are_not_given_are_not_written(): void
    {
        $tag = $this->tag($this->render('<x-architect::text>x</x-architect::text>'), 'arch-text');

        foreach (['data-size', 'data-weight', 'data-leading', 'data-color', 'data-align', 'data-transform', 'data-truncate', 'data-mono', 'data-italic'] as $attribute) {
            $this->assertStringNotContainsString($attribute, $tag);
        }
    }

    public function test_the_element_is_separate_from_the_look(): void
    {
        $this->assertStringStartsWith('<h2', trim($this->render('<x-architect::text tag="h2" size="md">Title</x-architect::text>')));
        $this->assertStringEndsWith('</h2>', trim($this->render('<x-architect::text tag="h2">Title</x-architect::text>')));
        $this->assertStringStartsWith('<span', trim($this->render('<x-architect::text tag="span">x</x-architect::text>')));

        foreach (Text::TAGS as $tag) {
            $this->assertStringStartsWith('<'.$tag, trim($this->render('<x-architect::text tag="'.$tag.'">x</x-architect::text>')));
        }
    }

    public function test_the_tag_is_a_closed_list(): void
    {
        config(['app.debug' => false]);

        foreach (['script', 'iframe', 'a', 'p onclick=alert(1)', 'p><script>', '', 'img'] as $bad) {
            $html = trim($this->render('<x-architect::text :tag="$t">x</x-architect::text>', ['t' => $bad]));

            $this->assertStringStartsWith('<p', $html, $bad);
            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringNotContainsString('onclick', $html);
        }
    }

    public function test_the_class_is_merged_and_other_attributes_and_helpers_work(): void
    {
        $tag = $this->tag($this->render('<x-architect::text class="mine" id="t" size="sm" margin-y="md" background="surface-alt" radius="md" padding="sm">x</x-architect::text>'), 'arch-text');

        $this->assertStringContainsString('class="arch-text mine"', $tag);
        $this->assertStringContainsString('id="t"', $tag);

        foreach (['data-arch-bg="surface-alt"', 'data-arch-radius="md"', 'data-arch-p="sm"', 'data-arch-my="md"'] as $expected) {
            $this->assertStringContainsString($expected, $tag);
        }
    }

    public function test_it_can_change_size_at_a_breakpoint(): void
    {
        $tag = $this->tag($this->render('<x-architect::text size="md" size:lg="xl" weight:md="bold">x</x-architect::text>'), 'arch-text');

        $this->assertStringContainsString('data-size="md"', $tag);
        $this->assertStringContainsString('data-arch-responsive', $tag);
        $this->assertStringContainsString('&quot;data-size&quot;:{&quot;lg&quot;:&quot;xl&quot;}', $tag);
        $this->assertStringContainsString('&quot;data-weight&quot;:{&quot;md&quot;:&quot;bold&quot;}', $tag);
    }

    public function test_it_honours_visible(): void
    {
        $this->assertSame('', trim($this->render('<x-architect::text :visible="false">secret</x-architect::text>')));
        $this->assertStringContainsString('shown', $this->render('<x-architect::text :visible="true">shown</x-architect::text>'));
    }

    public function test_bad_values_are_ignored_in_production(): void
    {
        config(['app.debug' => false]);

        foreach (['size' => 'huge', 'weight' => 'black', 'leading' => 'x', 'color' => 'red', 'align' => 'start', 'transform' => 'x"><b>'] as $prop => $bad) {
            $tag = $this->tag($this->render('<x-architect::text :'.$prop.'="$v">x</x-architect::text>', ['v' => $bad]), 'arch-text');

            $this->assertStringNotContainsString('data-'.$prop, $tag, "{$prop}={$bad}");
            $this->assertStringNotContainsString('<b>', $tag);
        }
    }

    public function test_a_bad_value_is_loud_in_debug(): void
    {
        config(['app.debug' => true]);

        $this->expectException(ViewException::class);
        $this->expectExceptionMessage("'huge' is not a valid value for the text size prop");

        $this->render('<x-architect::text size="huge">x</x-architect::text>');
    }

    public function test_values_are_case_insensitive_and_trimmed(): void
    {
        $this->assertStringContainsString('data-size="lg"', $this->tag($this->render('<x-architect::text size=" LG ">x</x-architect::text>'), 'arch-text'));
    }

    public function test_the_content_is_escaped(): void
    {
        $this->assertStringContainsString('&lt;script&gt;', $this->render('<x-architect::text>{{ $v }}</x-architect::text>', ['v' => '<script>alert(1)</script>']));
    }
}
