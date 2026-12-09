<?php

declare(strict_types=1);

namespace Entelechy\Architect\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use InvalidArgumentException;

class RevealGroup extends Component
{
    public bool $architectRevealExclusive;

    public ?string $architectRevealName;

    public function __construct(bool $exclusive = false, ?string $name = null)
    {
        if ($exclusive && ($name === null || trim($name) === '')) {
            throw new InvalidArgumentException('An exclusive reveal group requires a unique non-empty name.');
        }

        $this->architectRevealExclusive = $exclusive;
        $this->architectRevealName = $name;
    }

    public function render(): View
    {
        return view('architect::components.reveal-group');
    }
}
