<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Style;

use InvalidArgumentException;

final class LayoutOptions
{
    /** @param list<string> $allowed */
    public static function choice(string $name, mixed $value, array $allowed): string
    {
        if (! is_string($value) || ! in_array($value, $allowed, true)) {
            throw new InvalidArgumentException("Invalid {$name}; expected ".implode(', ', $allowed).'.');
        }

        return $value;
    }

    public static function columns(string $name, mixed $value): int
    {
        if (! is_int($value) || $value < 1 || $value > 12) {
            throw new InvalidArgumentException("Invalid {$name}; expected an integer from 1 to 12.");
        }

        return $value;
    }
}
