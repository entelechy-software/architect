<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Style;

/**
 * For an Architect class-backed component: lets `visible` and `can` stop it from rendering (see StyleVisibility).
 *
 * Blade only hands a class-backed component the attributes its constructor names, so the class must declare
 * `public mixed $visible = true` and `public ?string $can = null` as constructor parameters.
 *
 * @property mixed $visible
 * @property string|null $can
 */
trait HasStyleVisibility
{
    public function shouldRender(): bool
    {
        return StyleVisibility::allowed(['visible' => $this->visible, 'can' => $this->can]);
    }
}
