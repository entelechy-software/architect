<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

/**
 * Boolean on/off switch, renders as a pill toggle.
 */
class Toggle extends Field
{
    private ?string $onLabel = null;

    private ?string $offLabel = null;

    public function onLabel(string $label): static
    {
        $clone = clone $this;
        $clone->onLabel = $label;

        return $clone;
    }

    public function offLabel(string $label): static
    {
        $clone = clone $this;
        $clone->offLabel = $label;

        return $clone;
    }

    public function getOnLabel(): string
    {
        return $this->onLabel ?? __('architect::architect.form_toggle_on');
    }

    public function getOffLabel(): string
    {
        return $this->offLabel ?? __('architect::architect.form_toggle_off');
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.toggle';
    }

    public function getRules(): array
    {
        $rules = parent::getRules();
        if ($this->isRequired()) {
            $rules[0] = 'accepted';
        }
        $rules[] = 'boolean';

        return $rules;
    }
}
