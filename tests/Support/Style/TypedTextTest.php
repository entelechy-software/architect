<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Style;

use Entelechy\Architect\View\Components\TypedText;
use Illuminate\View\ViewException;

class TypedTextTest extends StyleTestCase
{
    private const PROPOSED = '<x-architect::typed-text :strings="[\'Welcome to Architect\', \'Build faster.\', \'Ship with confidence.\']" :loop="true" />';

    /** @return array<string, mixed> the options the Alpine component was given */
    private function optionsOf(string $html): array
    {
        $this->assertSame(1, preg_match("/architectTypedText\(JSON\.parse\('(.*?)'\)\)/s", $html, $m), $html);

        // The JSON sits inside a JavaScript string literal, so its quotes are \u0022 escapes: decode the literal first.
        return json_decode((string) json_decode('"'.$m[1].'"', false, 8, JSON_THROW_ON_ERROR), true, 8, JSON_THROW_ON_ERROR);
    }

    public function test_the_proposed_example_works(): void
    {
        $html = $this->render(self::PROPOSED);

        $options = $this->optionsOf($html);
        $this->assertSame(['Welcome to Architect', 'Build faster.', 'Ship with confidence.'], $options['strings']);
        $this->assertTrue($options['loop']);
        $this->assertStringContainsString('class="arch-typed-text"', $html);
    }

    public function test_the_first_string_is_server_rendered_as_plain_text(): void
    {
        $html = $this->render(self::PROPOSED);

        $this->assertMatchesRegularExpression('/<span\s+x-text="shown"\s*>Welcome to Architect<\/span>/', $html);
    }

    public function test_the_animated_part_is_hidden_from_assistive_technology_and_the_strings_are_given_once(): void
    {
        $html = $this->render(self::PROPOSED);

        $this->assertMatchesRegularExpression('/<span class="arch-typed-text__text"\s+aria-hidden="true"\s*>/', $html);
        $this->assertStringContainsString('<span class="arch-sr-only">Welcome to Architect Build faster. Ship with confidence.</span>', $html);
        $this->assertStringContainsString('arch-typed-text__cursor" aria-hidden="true"', $html);
    }

    public function test_with_animations_off_it_is_just_the_first_string(): void
    {
        config(['architect.animations' => false]);
        $html = trim($this->render(self::PROPOSED));

        $this->assertStringNotContainsString('x-data', $html);
        $this->assertStringNotContainsString('data-armed', $html);
        $this->assertStringNotContainsString('arch-sr-only', $html);
        $this->assertStringNotContainsString('cursor', $html);
        $this->assertStringContainsString('Welcome to Architect', $html);
        $this->assertStringNotContainsString('Build faster', $html);
    }

    public function test_animate_false_does_the_same_for_one_instance(): void
    {
        $html = $this->render('<x-architect::typed-text :strings="[\'a\', \'b\']" :animate="false" />');

        $this->assertStringNotContainsString('x-data', $html);
        $this->assertStringContainsString('>a<', $html);
    }

    public function test_the_defaults_and_the_options_it_passes_on(): void
    {
        $options = $this->optionsOf($this->render('<x-architect::typed-text :strings="[\'a\']" />'));

        $this->assertSame(['strings' => ['a'], 'loop' => false, 'typeSpeed' => 60, 'deleteSpeed' => 35, 'pause' => 1500, 'startDelay' => 0, 'startOnVisible' => true], $options);

        $options = $this->optionsOf($this->render('<x-architect::typed-text :strings="[\'a\']" :loop="true" :type-speed="20" :delete-speed="10" :pause="500" :start-delay="250" :start-on-visible="false" />'));
        $this->assertSame(['strings' => ['a'], 'loop' => true, 'typeSpeed' => 20, 'deleteSpeed' => 10, 'pause' => 500, 'startDelay' => 250, 'startOnVisible' => false], $options);
    }

    public function test_speeds_are_clamped(): void
    {
        $options = $this->optionsOf($this->render('<x-architect::typed-text :strings="[\'a\']" :type-speed="0" :delete-speed="99999" :pause="-5" :start-delay="999999" />'));

        $this->assertSame([10, 1000, 0, 30000], [$options['typeSpeed'], $options['deleteSpeed'], $options['pause'], $options['startDelay']]);
    }

    public function test_cursor_and_reserve_are_switches(): void
    {
        $plain = $this->render('<x-architect::typed-text :strings="[\'a\', \'longer one\']" />');
        $this->assertStringContainsString('data-reserve', $plain);
        $this->assertMatchesRegularExpression('/<span class="arch-typed-text__sizer" aria-hidden="true">longer one<span class="arch-typed-text__cursor"><\/span><\/span>/', $plain, 'the hidden copy leaves room for the caret too');
        $this->assertStringContainsString('wire:ignore', $plain);
        $this->assertStringNotContainsString('data-no-cursor', $plain);

        $off = $this->render('<x-architect::typed-text :strings="[\'a\', \'longer one\']" :cursor="false" :reserve="false" />');
        $this->assertStringNotContainsString('data-reserve', $off);
        $this->assertStringNotContainsString('arch-typed-text__sizer', $off);
        $this->assertStringContainsString('data-no-cursor', $off);
        $this->assertStringNotContainsString('<span class="arch-typed-text__cursor"', $off);
    }

    public function test_strings_are_tidied_and_limited(): void
    {
        $component = new TypedText(['  spaced   out  ', '', '   ', 'line one
line two', 5, 1.5, str_repeat('x', 400)]);

        $this->assertSame(['spaced out', 'line one line two', '5', '1.5', str_repeat('x', 300)], $component->items);

        $many = new TypedText(array_map(fn (int $i): string => "s{$i}", range(1, 50)));
        $this->assertCount(TypedText::MAX_STRINGS, $many->items);
    }

    public function test_the_strings_are_only_ever_text(): void
    {
        $evil = '<script>alert(1)</script> & "quotes" \'single\' </span><b>';
        $html = $this->render('<x-architect::typed-text :strings="[$evil, \'ok\']" />', ['evil' => $evil]);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        // The same strings round-trip through the Alpine options intact.
        $this->assertSame([$evil, 'ok'], $this->optionsOf($html)['strings']);
        $this->assertSame(1, substr_count($html, 'x-data='), 'the attribute is not broken out of');
    }

    public function test_the_element_is_a_closed_list(): void
    {
        config(['app.debug' => false]);

        foreach (TypedText::TAGS as $tag) {
            $this->assertStringStartsWith('<'.$tag.' ', trim($this->render('<x-architect::typed-text tag="'.$tag.'" :strings="[\'a\']" />')));
        }

        foreach (['script', 'a', 'p onclick=alert(1)', ''] as $bad) {
            $html = trim($this->render('<x-architect::typed-text :tag="$t" :strings="[\'a\']" />', ['t' => $bad]));

            $this->assertStringStartsWith('<span ', $html, $bad);
            $this->assertStringNotContainsString('onclick', $html);
        }
    }

    public function test_bad_input_is_ignored_in_production_and_loud_in_debug(): void
    {
        config(['app.debug' => false]);
        $this->assertSame('', trim(strip_tags($this->render('<x-architect::typed-text :strings="[]" />'))));
        $this->assertStringNotContainsString('x-data="architectTypedText', $this->render('<x-architect::typed-text :strings="[\'\', \' \']" />'));

        config(['app.debug' => true]);

        foreach (['<x-architect::typed-text :strings="[]" />', '<x-architect::typed-text :strings="[[1]]" />', '<x-architect::typed-text :strings="[\'a\']" tag="script" />'] as $template) {
            try {
                $this->render($template);
                $this->fail('Expected an exception for '.$template);
            } catch (ViewException $e) {
                $this->assertStringContainsString('typed-text', $e->getMessage());
            }
        }
    }

    public function test_it_works_with_the_other_helpers_and_visible(): void
    {
        $html = $this->render('<x-architect::typed-text :strings="[\'a\']" tag="h2" class="mine" id="t" margin-y="md" size:lg="x" background="surface-alt" />');

        $this->assertMatchesRegularExpression('/^<h2 class="arch-typed-text mine"/', trim($html));
        $this->assertStringContainsString('data-arch-my="md"', $html);
        $this->assertStringContainsString('data-arch-bg="surface-alt"', $html);
        $this->assertStringContainsString('id="t"', $html);
        $this->assertSame('', trim($this->render('<x-architect::typed-text :strings="[\'secret\']" :visible="false" />')));
        $this->assertStringContainsString('shown', $this->render('<x-architect::typed-text :strings="[\'shown\']" :visible="true" />'));
    }

    public function test_the_stylesheet_has_the_rules_it_relies_on(): void
    {
        $css = (string) file_get_contents(__DIR__.'/../../../resources/css/architect.css');

        foreach (['.arch-typed-text[data-reserve] { display: inline-grid; }', '@keyframes arch-typed-blink', '@media (scripting: enabled)', '.arch-typed-text__cursor { display: none; }', '.arch-typed-text[data-no-cursor]'] as $needle) {
            $this->assertStringContainsString($needle, $css);
        }

        $this->assertMatchesRegularExpression('/@media \(prefers-reduced-motion: reduce\) \{\s*\.arch-typed-text__cursor \{ display: none; \}/', $css);
    }

    public function test_the_component_is_registered_in_the_javascript_bundle(): void
    {
        $entry = (string) file_get_contents(__DIR__.'/../../../resources/js/architect.js');

        $this->assertStringContainsString('registerArchitectTypedText(Alpine);', $entry);
    }
}
