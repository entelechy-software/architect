<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Style;

use Entelechy\Architect\Support\Style\StyleProps;
use Illuminate\View\ViewException;

class SpacingTest extends StyleTestCase
{
    /** @var array<string, string> */
    private const ATTRS = ['padding-x' => 'data-arch-px', 'padding-y' => 'data-arch-py', 'margin' => 'data-arch-m', 'margin-x' => 'data-arch-mx', 'margin-y' => 'data-arch-my', 'gap' => 'data-arch-gap'];

    public function test_margin_and_padding_work_on_any_component(): void
    {
        $tag = $this->tag($this->render('<x-architect::badge margin="lg" padding="sm">x</x-architect::badge>'), 'arch-badge');

        $this->assertStringContainsString('data-arch-m="lg"', $tag);
        $this->assertStringContainsString('data-arch-p="sm"', $tag);
        $this->assertStringNotContainsString(' margin=', $tag);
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

        foreach (StyleProps::tokens('padding') as $token) {
            $this->assertStringContainsString('[data-arch-p="'.$token.'"]', $css);
        }
    }

    public function test_the_scale_is_the_gap_tokens_and_only_margins_take_auto(): void
    {
        $this->assertSame(['none', 'xs', 'sm', 'md', 'lg', 'xl'], StyleProps::tokens('padding'));
        $this->assertSame(['none', 'xs', 'sm', 'md', 'lg', 'xl'], StyleProps::tokens('gap'));
        $this->assertSame(['none', 'xs', 'sm', 'md', 'lg', 'xl', 'auto'], StyleProps::tokens('margin-x'));
        $this->assertNotContains('auto', StyleProps::tokens('padding-x'));

        $css = (string) file_get_contents(__DIR__.'/../../../resources/css/architect.css');
        $this->assertStringContainsString('[data-arch-mx="auto"][data-arch-mx][data-arch-mx] { margin-left: auto; margin-right: auto; }', $css);
        $this->assertStringNotContainsString('data-arch-p="auto"', $css);
        $this->assertStringContainsString('[data-arch-gap="md"][data-arch-gap][data-arch-gap] { gap: var(--arch-gap-md); }', $css);
    }

    public function test_a_cards_padding_prop_still_means_the_body_padding(): void
    {
        $none = $this->render('<x-architect::card :padding="false">x</x-architect::card>');
        $token = $this->render('<x-architect::card padding="xl">x</x-architect::card>');
        $default = $this->render('<x-architect::card>x</x-architect::card>');

        $this->assertMatchesRegularExpression('/class="arch-card-body"\s+style="padding: 0"/', $none);
        $this->assertMatchesRegularExpression('/class="arch-card-body"\s+data-arch-p="xl"/', $token);
        $this->assertStringNotContainsString('data-arch-p', $this->tag($token, 'arch-card'), 'the root is not padded, the body is');
        $this->assertStringNotContainsString('data-arch-p', $default);
        $this->assertStringNotContainsString('style="padding', $default);
    }

    public function test_a_card_padding_helper_value_that_is_not_a_token_is_ignored(): void
    {
        $html = $this->render('<x-architect::card padding="9px">x</x-architect::card>');

        $this->assertStringNotContainsString('data-arch-p', $html);
        $this->assertStringNotContainsString('9px', $html);
    }

    public function test_the_axis_helpers_still_land_on_a_cards_root(): void
    {
        $tag = $this->tag($this->render('<x-architect::card padding-x="lg" margin-y="md" gap="sm">x</x-architect::card>'), 'arch-card');

        $this->assertStringContainsString('data-arch-px="lg"', $tag);
        $this->assertStringContainsString('data-arch-my="md"', $tag);
        $this->assertStringContainsString('data-arch-gap="sm"', $tag);
    }

    public function test_it_combines_with_the_other_helpers(): void
    {
        $tag = $this->tag($this->render('<x-architect::section padding="md" margin-x="auto" background="surface-alt" shadow="sm" radius="lg">x</x-architect::section>'), 'arch-section');

        foreach (['data-arch-p="md"', 'data-arch-mx="auto"', 'data-arch-bg="surface-alt"', 'data-arch-shadow="sm"', 'data-arch-radius="lg"'] as $expected) {
            $this->assertStringContainsString($expected, $tag);
        }
    }

    public function test_bad_values_are_rejected(): void
    {
        config(['app.debug' => false]);

        foreach (['md; color:red', '10px', '2rem', 'xxl', '1', '-1rem', 'calc(1px)', ''] as $bad) {
            foreach (['margin', 'padding-x', 'gap'] as $prop) {
                $this->assertStringNotContainsString('data-arch-', $this->tag($this->render('<x-architect::badge :'.$prop.'="$v">x</x-architect::badge>', ['v' => $bad]), 'arch-badge'), "{$prop}={$bad}");
            }
        }

        $this->assertStringNotContainsString('data-arch-px', $this->tag($this->render('<x-architect::badge padding-x="auto">x</x-architect::badge>'), 'arch-badge'), 'padding cannot be auto');
    }

    public function test_a_bad_value_is_loud_in_debug(): void
    {
        config(['app.debug' => true]);

        $this->expectException(ViewException::class);
        $this->expectExceptionMessage("'10px' is not a valid value for the margin prop");

        $this->render('<x-architect::badge margin="10px">x</x-architect::badge>');
    }
}
