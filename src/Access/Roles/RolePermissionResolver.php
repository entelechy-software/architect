<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Roles;

use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Permissions\AllowAllPermissionResolver;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A PermissionResolver that answers from Architect's roles.
 *
 * Set `architect.permissions.resolver` to this class. While roles are defined it is closed-world: a node is allowed only
 * when one of the user's roles grants it (and none denies it). While no roles are defined it hands every question to the
 * resolver named in `architect.permissions.inner` (the allow-all default), so turning it on before you have written any
 * roles locks nobody out.
 *
 * Per-record questions (`canOnRecord`) always go to the inner resolver, so `inner` can be the Laravel Gate resolver and
 * your policies keep deciding about individual records while roles decide about nodes.
 */
final class RolePermissionResolver implements PermissionResolver, RoleAwarePermissionResolver
{
    private ?PermissionResolver $inner = null;

    public function __construct(private readonly RoleRegistry $roles) {}

    public function can(?Authenticatable $user, string $node): bool
    {
        if ($this->roles->isEmpty()) {
            return $this->inner()->can($user, $node);
        }

        return $this->roles->can($user, $node);
    }

    public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
    {
        return $this->inner()->canOnRecord($user, $action, $record);
    }

    private function inner(): PermissionResolver
    {
        if ($this->inner !== null) {
            return $this->inner;
        }

        $class = config('architect.permissions.inner', AllowAllPermissionResolver::class);

        // Naming this class as its own inner resolver would never end.
        if (! is_string($class) || $class === self::class || ! is_a($class, PermissionResolver::class, true)) {
            $class = AllowAllPermissionResolver::class;
        }

        return $this->inner = app($class);
    }
}
