<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

/**
 * Repeatable key/value pairs (e.g. metadata, custom attributes).
 */
class KeyValue extends Field
{
    private ?string $keyLabel = null;

    private ?string $valueLabel = null;

    private ?string $addButtonLabel = null;

    public function keyLabel(string $label): static
    {
        $clone = clone $this;
        $clone->keyLabel = $label;

        return $clone;
    }

    public function valueLabel(string $label): static
    {
        $clone = clone $this;
        $clone->valueLabel = $label;

        return $clone;
    }

    public function addButtonLabel(string $label): static
    {
        $clone = clone $this;
        $clone->addButtonLabel = $label;

        return $clone;
    }

    public function getKeyLabel(): string
    {
        return $this->keyLabel ?? __('architect::architect.key_value_key_label');
    }

    public function getValueLabel(): string
    {
        return $this->valueLabel ?? __('architect::architect.key_value_value_label');
    }

    public function getAddButtonLabel(): string
    {
        return $this->addButtonLabel ?? __('architect::architect.key_value_add_row');
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.key-value';
    }

    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules[] = 'array';

        return $rules;
    }
}
