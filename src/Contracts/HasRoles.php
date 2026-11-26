<?php

declare(strict_types=1);

namespace Entelechy\Architect\Contracts;

/**
 * Implemented by a user model that knows its own Architect roles, the simplest way to tell Architect who has which role.
 *
 * Without it Architect also understands a Spatie-style `getRoleNames()` method and a `roles` or `role` attribute on the
 * user, or you can supply a callback with `Architect::resolveRolesUsing()`. See the Roles docs.
 */
interface HasRoles
{
    /** @return array<array-key, string> the names of the roles this user holds */
    public function architectRoles(): array;
}
