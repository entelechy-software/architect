<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

/** The value must lie on the step grid anchored at $base, allowing for binary floating-point error. */
final class NumericStep implements ValidationRule
{
    public function __construct(private readonly int|float $step, private readonly int|float $base = 0)
    {
        if (! is_finite((float) $step) || $step <= 0) {
            throw new InvalidArgumentException('A numeric step must be a positive finite number.');
        }
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value)) {
            return;
        }

        $steps = ((float) $value - (float) $this->base) / (float) $this->step;
        if (abs($steps - round($steps)) > 1e-9 * max(1.0, abs($steps))) {
            $fail(__('architect::architect.forms_numeric_step', ['step' => $this->step]));
        }
    }
}
