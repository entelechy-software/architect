<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Doctor;

use Entelechy\Architect\Support\Theme\Themes;

final class ThemeAuditor
{
    /** @return list<string> */
    public function findings(): array
    {
        $themes = app(Themes::class);
        $themes->refresh();

        return $themes->problems();
    }
}
