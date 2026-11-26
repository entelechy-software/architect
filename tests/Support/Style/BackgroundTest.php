<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Style;

use Entelechy\Architect\Support\Style\StyleProps;
use Illuminate\View\ViewException;

class BackgroundTest extends StyleTestCase
{
    public function test_a_background_token_becomes_a_hook_and_a_design_token(): void
    {
        $tag = $this->tag($this->render('<x-architect::card background="surface-alt">x</x-architect::card>'), 'arch-card');

        $this->assertStringContainsString('data-arch-bg="surface-alt"', $tag);
        $this->assertStringNotContainsString(' background=', $tag);
        $this->assertStringNotContainsString('style=', $tag, 'no inline style is needed, so it cannot clash with a component\'s own');
    }

    public function test_every_documented_token_resolves(): void
    {
        foreach (StyleProps::tokens('background') as $token) {
            $tag = $this->tag($this->render('<x-architect::card background="'.$token.'">x</x-architect::card>'), 'arch-card');

            $this->assertStringContainsString('data-arch-bg="'.$token.'"', $tag);
        }

        $this->assertSame(['surface', 'surface-alt', 'glass', 'primary-muted', 'success-muted', 'warning-muted', 'danger-muted', 'info-muted', 'transparent'], StyleProps::tokens('background'));
    }

    public function test_the_stylesheet_has_a_rule_for_every_token(): void
    {
        $css = (string) file_get_contents(__DIR__.'/../../../resources/css/architect.css');

        foreach (StyleProps::tokens('background') as $token) {
            $this->assertStringContainsString('[data-arch-bg="'.$token.'"]', $css, $token);
        }
    }

    public function test_a_bound_value_works_the_same(): void
    {
        $tag = $this->tag($this->render('<x-architect::card :background="$bg">x</x-architect::card>', ['bg' => 'info-muted']), 'arch-card');

        $this->assertStringContainsString('data-arch-bg="info-muted"', $tag);
    }

    public function test_it_works_on_class_backed_and_anonymous_components_alike(): void
    {
        $button = $this->render('<x-architect::button background="surface">Go</x-architect::button>');
        $badge = $this->render('<x-architect::badge background="danger-muted">Hot</x-architect::badge>');
        $callout = $this->render('<x-architect::callout background="surface">Hi</x-architect::callout>');

        $this->assertStringContainsString('data-arch-bg="surface"', $this->tag($button, 'arch-button'));
        $this->assertStringContainsString('data-arch-bg="danger-muted"', $this->tag($badge, 'arch-badge'));
        $this->assertStringContainsString('data-arch-bg="surface"', $this->tag($callout, 'arch-callout'));
    }

    public function test_it_keeps_the_components_own_attributes_classes_and_style(): void
    {
        $tag = $this->tag($this->render('<x-architect::card background="surface-alt" class="mine" id="c1" style="color: red" data-x="1">x</x-architect::card>'), 'arch-card');

        $this->assertStringContainsString('class="arch-card mine"', $tag);
        $this->assertStringContainsString('id="c1"', $tag);
        $this->assertStringContainsString('data-x="1"', $tag);
        $this->assertStringContainsString('style="color: red;"', $tag);
        $this->assertStringContainsString('data-arch-bg="surface-alt"', $tag);
    }

    public function test_a_component_without_helper_props_is_untouched(): void
    {
        $tag = $this->tag($this->render('<x-architect::card class="mine">x</x-architect::card>'), 'arch-card');

        $this->assertStringNotContainsString('data-arch-bg', $tag);
        $this->assertStringNotContainsString('style=', $tag);
    }

    public function test_an_unknown_value_is_a_loud_error_while_developing(): void
    {
        config(['app.debug' => true]);

        $this->expectException(ViewException::class);
        $this->expectExceptionMessage("'red' is not a valid value for the background prop");

        $this->render('<x-architect::card background="red">x</x-architect::card>');
    }

    public function test_an_unknown_value_is_ignored_in_production(): void
    {
        config(['app.debug' => false]);

        foreach (['red', 'url(javascript:alert(1))', 'surface; color: red', '"><script>alert(1)</script>', '#fff', ''] as $bad) {
            $html = $this->render('<x-architect::card :background="$bg">x</x-architect::card>', ['bg' => $bad]);
            $tag = $this->tag($html, 'arch-card');

            $this->assertStringNotContainsString('data-arch-bg', $tag, $bad);
            $this->assertStringNotContainsString('<script>', $html, $bad);
        }
    }

    public function test_a_non_string_value_is_refused(): void
    {
        config(['app.debug' => false]);

        $this->assertStringNotContainsString('data-arch-bg', $this->tag($this->render('<x-architect::card :background="[1]">x</x-architect::card>'), 'arch-card'));
        $this->assertStringNotContainsString('data-arch-bg', $this->tag($this->render('<x-architect::card :background="true">x</x-architect::card>'), 'arch-card'));
    }

    public function test_a_component_that_declares_the_prop_keeps_it(): void
    {
        $this->assertContains('width', StyleProps::declaredBy(__DIR__.'/../../../resources/views/components/slide-over.blade.php'));
        $this->assertContains('padding', StyleProps::declaredBy(__DIR__.'/../../../resources/views/components/card.blade.php'));
        $this->assertSame([], StyleProps::declaredBy('/no/such/file.blade.php'));
    }

    public function test_the_composer_runs_for_components_inside_other_components(): void
    {
        $html = $this->render('<x-architect::card><x-architect::badge background="success-muted">In</x-architect::badge></x-architect::card>');

        $this->assertStringContainsString('data-arch-bg="success-muted"', $html);
    }
}
