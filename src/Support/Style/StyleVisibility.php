<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Style;

use Closure;
use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Support\ArchitectUser;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\AnonymousComponent;
use Illuminate\View\Component;
use ReflectionProperty;

/**
 * `visible` and `can` on any Architect component: `<x-architect::card :visible="$user->can('view-reports')">`.
 *
 * A component that is not visible is not rendered at all: its markup and its slot never reach the page, so nothing
 * hidden this way can be read from the HTML. (A CSS-hidden element would still be in the source.)
 *
 * Blade decides whether to render a component by asking the component, so the check has to happen when the component
 * object is made. install() sets Laravel's component resolver (the one hook Blade offers for that) to make Architect's
 * anonymous components answer shouldRender(); class-backed ones (Button) get `visible` and `can` as constructor
 * parameters and use HasStyleVisibility. Any
 * resolver the application already set is kept and called for every other component.
 */
final class StyleVisibility
{
    /** Values that mean "hide". Anything else, including a missing prop, means "show". */
    private const FALSY = ['false', '0', 'no', 'off', 'hidden', ''];

    private static ?Closure $installed = null;

    private static ?Closure $chained = null;

    public static function install(): void
    {
        $current = self::currentResolver();

        // Installing twice (a second application boot) must not stack another layer on top of our own.
        $previous = $current === self::$installed ? self::$chained : $current;
        self::$chained = $previous !== null ? Closure::fromCallable($previous) : null;

        self::$installed = function (string $class, array $data) use ($previous) {
            if ($class === AnonymousComponent::class && self::isOurs($data['view'] ?? null)) {
                return new VisibleAnonymousComponent($data['view'], $data['data'] ?? [], self::allowed($data['data'] ?? []));
            }

            return $previous !== null ? $previous($class, $data) : Container::getInstance()->make($class, $data);
        };

        Component::resolveComponentsUsing(self::$installed);
    }

    /**
     * Whether a component with these attributes may be shown.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function allowed(array $data): bool
    {
        if (array_key_exists('visible', $data) && ! self::truthy($data['visible'])) {
            return false;
        }

        if (isset($data['can']) && is_string($data['can']) && $data['can'] !== '') {
            return app(PermissionResolver::class)->can(ArchitectUser::current(), $data['can']);
        }

        return true;
    }

    public static function truthy(mixed $value): bool
    {
        if ($value instanceof Closure) {
            $value = $value();
        }

        if (is_string($value)) {
            return ! in_array(strtolower(trim($value)), self::FALSY, true);
        }

        return (bool) $value;
    }

    private static function isOurs(mixed $view): bool
    {
        if (! is_string($view)) {
            return false;
        }

        if (str_starts_with($view, 'architect::')) {
            return true;
        }

        foreach (Blade::getAnonymousComponentPaths() as $path) {
            if (($path['prefix'] ?? null) === 'architect' && str_starts_with($view, $path['prefixHash'].'::')) {
                return true;
            }
        }

        return false;
    }

    private static function currentResolver(): ?callable
    {
        $property = new ReflectionProperty(Component::class, 'componentsResolver');
        $resolver = $property->getValue();

        return is_callable($resolver) ? $resolver : null;
    }
}
