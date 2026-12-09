<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A list must not contain the same scalar value twice. */
final class DistinctList implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        $seen = [];
        foreach ($value as $item) {
            if (! is_scalar($item)) {
                continue;
            }
            if (isset($seen[(string) $item])) {
                $fail(__('architect::architect.forms_list_duplicate'));

                return;
            }
            $seen[(string) $item] = true;
        }
    }
}
