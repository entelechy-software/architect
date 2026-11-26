<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Style;

use Illuminate\Contracts\View\View;
use Illuminate\View\ComponentAttributeBag;

/** View composer for `architect::components.*`: turns the style helper props on any Architect component into markup. */
final class StyleComposer
{
    public function compose(View $view): void
    {
        $bag = $view->getData()['attributes'] ?? null;

        if (! $bag instanceof ComponentAttributeBag) {
            return;
        }

        $path = method_exists($view, 'getPath') ? (string) $view->getPath() : '';
        $styled = StyleProps::apply($bag, StyleProps::declaredBy($path));

        if ($styled !== $bag) {
            $view->with('attributes', $styled);
        }
    }
}
