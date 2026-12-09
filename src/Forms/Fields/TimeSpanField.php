<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

use Entelechy\Architect\Forms\Fields\Concerns\HasClockOptions;

class TimeSpanField extends Field
{
    use HasClockOptions;

    private bool $overnight = false;

    public function allowOvernight(bool $allow = true): static
    {
        $clone = clone $this;
        $clone->overnight = $allow;

        return $clone;
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.time-span';
    }

    public function getRules(): array
    {
        return [...parent::getRules(), $this->clockRule(range: true, overnight: $this->overnight)];
    }
}
