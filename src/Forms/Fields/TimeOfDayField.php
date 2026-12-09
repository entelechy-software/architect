<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

use Entelechy\Architect\Forms\Fields\Concerns\HasClockOptions;

class TimeOfDayField extends Field
{
    use HasClockOptions;

    public function getViewName(): string
    {
        return 'architect::forms.fields.time-of-day';
    }

    public function getRules(): array
    {
        return [...parent::getRules(), $this->clockRule()];
    }
}
