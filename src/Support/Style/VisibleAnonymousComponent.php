<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Style;

use Illuminate\View\AnonymousComponent;

/** An Architect view-only component that Blade will skip entirely when its `visible` or `can` says so. */
final class VisibleAnonymousComponent extends AnonymousComponent
{
    /** @param  array<string, mixed>  $data */
    public function __construct(string $view, array $data, private readonly bool $visible)
    {
        parent::__construct($view, $data);
    }

    public function shouldRender(): bool
    {
        return $this->visible;
    }
}
