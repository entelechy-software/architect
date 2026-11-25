<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

use Closure;

/**
 * Read-only label / value pair rendered in the form.
 *
 * Posts no value back to the server. Used for showing computed or
 * contextual data (e.g. "Created: 12 May 2026") inside the form.
 */
class DisplayField extends Field
{
    private ?Closure $formatter = null;

    /**
     * Format the value for display, for example `fn ($v) => '£'.number_format((float) $v, 2)`. Applies to the
     * default value and to a value calculated with computedFrom().
     *
     * @param  Closure(mixed): mixed  $formatter
     */
    public function formatUsing(Closure $formatter): static
    {
        $clone = clone $this;
        $clone->formatter = $formatter;

        return $clone;
    }

    /** The text shown for $value after formatting; arrays are joined with commas. */
    public function formatValue(mixed $value): string
    {
        $value = $this->formatter !== null ? ($this->formatter)($value) : $value;

        return match (true) {
            is_array($value) => implode(', ', array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', $value)),
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value) => (string) $value,
            $value instanceof \Stringable => (string) $value,
            default => '',
        };
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.display';
    }

    public function getRules(): array
    {
        // No value is posted; nothing to validate.
        return [];
    }
}
