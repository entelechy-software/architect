<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Contracts;

use Closure;

/**
 * Implemented by fields with individually locked (disabled) options. During sanitisation the engine passes the
 * submitted value and the value captured at mount; the field returns the submitted value with every locked
 * option restored to its mounted state.
 */
interface LocksSubmittedValue
{
    /** @param Closure(string): mixed $get */
    public function lockSubmittedValue(mixed $submitted, mixed $original, Closure $get): mixed;
}
