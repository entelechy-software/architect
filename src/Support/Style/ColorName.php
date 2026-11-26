<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Style;

use InvalidArgumentException;

/**
 * The colour vocabulary of the Colors page, for components that take a `color` prop: the semantic names, with
 * green/red/yellow/blue accepted as aliases for success/danger/warning/info.
 */
final class ColorName
{
    /** @var array<string, string> */
    public const ALIASES = ['green' => 'success', 'red' => 'danger', 'yellow' => 'warning', 'blue' => 'info'];

    /**
     * The canonical name for a colour, or null for none. An unknown colour is loud while developing and ignored in production.
     *
     * @param  list<string>  $allowed  The canonical names this component has styles for.
     */
    public static function resolve(mixed $color, array $allowed, string $component): ?string
    {
        if ($color === null || $color === '' || $color === false) {
            return null;
        }

        $name = is_string($color) ? strtolower(trim($color)) : '';
        $name = self::ALIASES[$name] ?? $name;

        if (in_array($name, $allowed, true)) {
            return $name;
        }

        if (config('app.debug')) {
            throw new InvalidArgumentException('\''.(is_scalar($color) ? (string) $color : gettype($color))."' is not a valid color for {$component} (".implode(', ', $allowed).', or green, red, yellow, blue).');
        }

        return null;
    }
}
