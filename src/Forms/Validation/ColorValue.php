<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

/** Accepts one CSS colour notation (hex, rgb or hsl), with an alpha channel only when allowed. */
final class ColorValue implements ValidationRule
{
    public const FORMATS = ['hex', 'rgb', 'hsl'];

    public function __construct(private readonly string $format = 'hex', private readonly bool $alpha = false)
    {
        if (! in_array($format, self::FORMATS, true)) {
            throw new InvalidArgumentException('Colour format must be hex, rgb or hsl.');
        }
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! $this->matches(trim($value))) {
            $fail(__('architect::architect.forms_color_invalid', ['format' => strtoupper($this->format)]));
        }
    }

    private function matches(string $value): bool
    {
        if ($this->format === 'hex') {
            return preg_match($this->alpha ? '/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i' : '/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $value) === 1;
        }

        $number = '(\d+(?:\.\d+)?)';
        $pattern = $this->format === 'rgb'
            ? "/^rgba?\\(\\s*{$number}%?\\s*[, ]\\s*{$number}%?\\s*[, ]\\s*{$number}%?\\s*(?:[,\\/]\\s*{$number}(%?)\\s*)?\\)$/i"
            : "/^hsla?\\(\\s*{$number}(?:deg)?\\s*[, ]\\s*{$number}%\\s*[, ]\\s*{$number}%\\s*(?:[,\\/]\\s*{$number}(%?)\\s*)?\\)$/i";
        if (preg_match($pattern, $value, $parts) !== 1) {
            return false;
        }

        $hasAlpha = isset($parts[4]) && $parts[4] !== '';
        if ($hasAlpha && (! $this->alpha || (float) $parts[4] > (($parts[5] ?? '') === '%' ? 100 : 1))) {
            return false;
        }

        $limits = $this->format === 'rgb'
            ? [str_contains($value, '%') ? 100 : 255, str_contains($value, '%') ? 100 : 255, str_contains($value, '%') ? 100 : 255]
            : [360, 100, 100];

        foreach ($limits as $index => $limit) {
            if ((float) $parts[$index + 1] > $limit) {
                return false;
            }
        }

        return true;
    }
}
