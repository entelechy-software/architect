<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The user Architect checks permissions against: the one on the guard named by
 * `architect.auth_guard` (the guard Architect's own routes authenticate with), or the application's
 * default guard when none is configured.
 *
 * Livewire's update requests do not pass through Architect's route middleware, so a bare
 * `auth()->user()` would read the default guard and could differ from the guard the page was
 * authenticated with.
 */
final class ArchitectUser
{
    public static function current(): ?Authenticatable
    {
        $guard = config('architect.auth_guard');

        return is_string($guard) && $guard !== ''
            ? auth()->guard($guard)->user()
            : auth()->user();
    }
}
