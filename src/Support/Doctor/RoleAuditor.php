<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Doctor;

use Entelechy\Architect\Access\Roles\Role;
use Entelechy\Architect\Access\Roles\RoleAwarePermissionResolver;
use Entelechy\Architect\Access\Roles\RolePermissionResolver;
use Entelechy\Architect\Access\Roles\RoleRegistry;

/** Reports role definitions Architect would silently ignore, and roles that are defined but not in force. */
final class RoleAuditor
{
    /** @return list<string> */
    public function findings(): array
    {
        $roles = app(RoleRegistry::class);
        $roles->refresh();
        $problems = [];
        $config = config('architect.roles.definitions', []);

        if (! is_array($config)) {
            return ['architect.roles.definitions must be an array of named roles.'];
        }

        foreach ($config as $name => $_) {
            if (! Role::validName($name)) {
                $problems[] = 'architect.roles.definitions.'.$name.' is ignored: a role name is letters, digits, spaces and - _ . : (up to 60 characters).';
            }
        }

        foreach ($roles->all() as $role) {
            array_push($problems, ...$role->problems);

            foreach ($role->inherits as $parent) {
                if (! $roles->has($parent)) {
                    $problems[] = "Role '{$role->name}' inherits from '{$parent}', which is not defined.";
                }
            }

            if ($this->loops($roles, $role->name)) {
                $problems[] = "Role '{$role->name}' inherits from itself through a loop; the loop is ignored.";
            }

            if ($role->allow === [] && $role->deny === [] && $role->inherits === []) {
                $problems[] = "Role '{$role->name}' has no permissions and inherits nothing, so it grants nothing.";
            }
        }

        $resolver = config('architect.permissions.resolver');

        $roleAware = $resolver === RolePermissionResolver::class
            || (is_string($resolver) && is_a($resolver, RoleAwarePermissionResolver::class, true));

        if (! $roles->isEmpty() && ! $roleAware) {
            $problems[] = 'Roles are defined but architect.permissions.resolver is not '.RolePermissionResolver::class.', so they do not control any permission node. (They still answer Architect::roles()->can() and, with architect.roles.gate on, the Gate.)';
        }

        $inner = config('architect.permissions.inner');

        if ($inner !== null && $inner === RolePermissionResolver::class) {
            $problems[] = 'architect.permissions.inner cannot be the role resolver itself; AllowAllPermissionResolver is used instead.';
        }

        return $problems;
    }

    private function loops(RoleRegistry $roles, string $start): bool
    {
        $seen = [];
        $queue = [$start];

        while ($queue !== []) {
            $current = array_shift($queue);

            foreach ($roles->get($current)->inherits ?? [] as $parent) {
                if ($parent === $start) {
                    return true;
                }

                if (! isset($seen[$parent])) {
                    $seen[$parent] = true;
                    $queue[] = $parent;
                }
            }
        }

        return false;
    }
}
