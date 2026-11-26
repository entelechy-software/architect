<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Style;

use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Support\Style\StyleProps;
use Entelechy\Architect\Support\Style\StyleVisibility;
use Entelechy\Architect\View\Components\Button;
use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Component;
use Illuminate\View\ComponentAttributeBag;
use ReflectionProperty;

class VisibilityTest extends StyleTestCase
{
    public function test_a_hidden_component_renders_nothing_at_all(): void
    {
        $html = $this->render('before<x-architect::card :visible="false">SECRET-REPORT <x-architect::badge>inner</x-architect::badge></x-architect::card>after');

        $this->assertSame('beforeafter', $html);
        $this->assertStringNotContainsString('SECRET-REPORT', $html);
    }

    public function test_a_visible_component_renders_without_the_prop_as_an_attribute(): void
    {
        $html = $this->render('<x-architect::card :visible="true" id="c">shown</x-architect::card>');

        $this->assertStringContainsString('shown', $html);
        $this->assertStringContainsString('id="c"', $html);
        $this->assertStringNotContainsString('visible', $html);
    }

    public function test_it_follows_a_condition_in_the_view(): void
    {
        $template = '<x-architect::badge :visible="$user->can(\'view-reports\')">Reports</x-architect::badge>';
        $user = new class
        {
            public function __construct(public bool $allowed = false) {}

            public function can(string $ability): bool
            {
                return $this->allowed && $ability === 'view-reports';
            }
        };

        $this->assertSame('', trim($this->render($template, ['user' => $user])));
        $user->allowed = true;
        $this->assertStringContainsString('Reports', $this->render($template, ['user' => $user]));
    }

    public function test_what_counts_as_hidden(): void
    {
        foreach ([false, null, 0, '0', 'false', 'no', 'off', '', ' FALSE '] as $falsy) {
            $this->assertSame('', trim($this->render('<x-architect::badge :visible="$v">x</x-architect::badge>', ['v' => $falsy])), var_export($falsy, true));
        }

        foreach ([true, 1, '1', 'true', 'yes', 'anything', [1]] as $truthy) {
            $this->assertStringContainsString('x', $this->render('<x-architect::badge :visible="$v">x</x-architect::badge>', ['v' => $truthy]), var_export($truthy, true));
        }

        $this->assertSame('', trim($this->render('<x-architect::badge visible="false">x</x-architect::badge>')));
        $this->assertStringContainsString('x', $this->render('<x-architect::badge>x</x-architect::badge>'), 'no prop at all means visible');
    }

    public function test_a_closure_is_called(): void
    {
        $this->assertSame('', trim($this->render('<x-architect::badge :visible="$f">x</x-architect::badge>', ['f' => fn () => false])));
        $this->assertStringContainsString('x', $this->render('<x-architect::badge :visible="$f">x</x-architect::badge>', ['f' => fn () => true]));
    }

    public function test_it_works_on_a_class_backed_component_too(): void
    {
        $this->assertSame('', trim($this->render('<x-architect::button :visible="false">Delete</x-architect::button>')));
        $this->assertStringContainsString('Delete', $this->render('<x-architect::button :visible="true">Delete</x-architect::button>'));
        $this->assertStringNotContainsString('visible', $this->render('<x-architect::button :visible="true">Delete</x-architect::button>'));
    }

    public function test_can_asks_the_permission_resolver(): void
    {
        $this->app->bind(PermissionResolver::class, fn () => new class implements PermissionResolver
        {
            public function can(?Authenticatable $user, string $node): bool
            {
                return $node === 'reports.view';
            }

            public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
            {
                return false;
            }
        });

        $this->assertStringContainsString('yes', $this->render('<x-architect::badge can="reports.view">yes</x-architect::badge>'));
        $this->assertSame('', trim($this->render('<x-architect::badge can="reports.edit">no</x-architect::badge>')));
        $this->assertSame('', trim($this->render('<x-architect::button can="reports.edit">no</x-architect::button>')));
        $this->assertStringNotContainsString('can=', $this->render('<x-architect::badge can="reports.view">yes</x-architect::badge>'));
    }

    public function test_visible_and_can_must_both_allow(): void
    {
        $this->app->bind(PermissionResolver::class, fn () => new class implements PermissionResolver
        {
            public function can(?Authenticatable $user, string $node): bool
            {
                return true;
            }

            public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
            {
                return true;
            }
        });

        $this->assertSame('', trim($this->render('<x-architect::badge can="a" :visible="false">x</x-architect::badge>')));
        $this->assertStringContainsString('x', $this->render('<x-architect::badge can="a" :visible="true">x</x-architect::badge>'));
    }

    public function test_the_default_resolver_allows_everything(): void
    {
        $this->assertStringContainsString('x', $this->render('<x-architect::badge can="anything.at.all">x</x-architect::badge>'));
    }

    public function test_other_components_and_other_helpers_are_unaffected(): void
    {
        $this->assertSame('plain', trim($this->render('<x-dynamic-component component="architect::badge" :visible="false">x</x-dynamic-component>plain')));
        $html = $this->render('<x-architect::card :visible="true" background="surface" shadow="md">x</x-architect::card>');
        $this->assertStringContainsString('data-arch-bg="surface"', $html);
        $this->assertStringContainsString('data-arch-shadow="md"', $html);
    }

    public function test_an_applications_own_components_are_not_touched(): void
    {
        $this->app['view']->addNamespace('mine', __DIR__);
        file_put_contents(__DIR__.'/mine-widget.blade.php', '<i>{{ $slot }}</i>');

        try {
            Component::resolveComponentsUsing(null);
            StyleVisibility::install();
            Blade::anonymousComponentPath(__DIR__, 'mine');

            $html = $this->render('<x-mine::mine-widget :visible="false">kept</x-mine::mine-widget>');

            $this->assertStringContainsString('kept', $html, 'only Architect components honour visible');
        } finally {
            @unlink(__DIR__.'/mine-widget.blade.php');
        }
    }

    public function test_an_existing_component_resolver_is_kept_for_everything_else(): void
    {
        $property = new ReflectionProperty(Component::class, 'componentsResolver');
        $original = $property->getValue();
        $calls = [];

        try {
            Component::resolveComponentsUsing(function (string $class, array $data) use (&$calls) {
                $calls[] = $class;

                return Container::getInstance()->make($class, $data);
            });
            StyleVisibility::install();

            $this->render('<x-architect::button>go</x-architect::button>');
            $this->assertContains(Button::class, $calls, 'the application\'s resolver still makes class components');
            $this->assertSame('', trim($this->render('<x-architect::button :visible="false">go</x-architect::button>')));
        } finally {
            Component::resolveComponentsUsing($original);
        }
    }

    public function test_if_the_resolver_was_replaced_the_composer_hides_the_component_as_a_fallback(): void
    {
        $bag = new ComponentAttributeBag(['visible' => false, 'class' => 'x']);
        $out = StyleProps::apply($bag)->getAttributes();

        $this->assertSame('hidden', $out['hidden']);
        $this->assertArrayHasKey('data-arch-hidden', $out);
        $this->assertArrayNotHasKey('visible', $out);

        $shown = StyleProps::apply(new ComponentAttributeBag(['visible' => true, 'can' => 'x']))->getAttributes();
        $this->assertArrayNotHasKey('hidden', $shown);
        $this->assertArrayNotHasKey('visible', $shown);
        $this->assertArrayNotHasKey('can', $shown);

        $css = (string) file_get_contents(__DIR__.'/../../../resources/css/architect.css');
        $this->assertStringContainsString('[data-arch-hidden][data-arch-hidden][data-arch-hidden] { display: none !important; }', $css);
    }

    public function test_truthy_is_the_single_rule(): void
    {
        $this->assertFalse(StyleVisibility::truthy('Hidden'));
        $this->assertTrue(StyleVisibility::truthy('visible'));
        $this->assertFalse(StyleVisibility::allowed(['visible' => 'false']));
        $this->assertTrue(StyleVisibility::allowed([]));
    }
}
