<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Roles;

use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Lets Laravel's own authorisation see Architect's roles, so `$user->can('invoices.view')`, `@can('invoices.view')` and
 * `Gate::allows('invoices.*')`-style checks agree with `can="invoices.view"` on an Architect component.
 *
 * Enabled by `architect.roles.gate`. It only ever adds to what the Gate allows or denies explicitly: a role that grants the
 * ability allows it, a role that denies it refuses it, and anything the roles do not mention is left to the Gate's other
 * rules and policies untouched (the callback returns null).
 */
final class RoleGate
{
    public static function register(GateContract $gate, RoleRegistry $roles): void
    {
        $gate->before(function (?Authenticatable $user, string $ability) use ($roles): ?bool {
            if ($user === null || $roles->isEmpty()) {
                return null;
            }

            return $roles->decide($roles->rolesFor($user), $ability);
        });
    }
}
