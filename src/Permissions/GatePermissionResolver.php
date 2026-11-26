<?php

declare(strict_types=1);

namespace Entelechy\Architect\Permissions;

use Entelechy\Architect\Contracts\PermissionResolver;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

/**
 * A PermissionResolver that asks Laravel's Gate, so whatever already answers `$user->can('members.view')` answers Architect.
 *
 * That is every ability you `Gate::define()`, any `Gate::before()` hook, and packages that plug into the Gate, Spatie
 * Laravel-Permission among them (its permissions become Gate abilities). Set `architect.permissions.resolver` to this class.
 *
 * A permission node is an ability name: `Gate::allows('members.view')`. A per-record question is a policy ability on the
 * record, `Gate::allows('update', $record)`, but only where one is defined: Architect's own `canOnRecord($user, 'act', …)`
 * has no policy method, and a record with no rule for the action is not refused (the node check already ran).
 */
final class GatePermissionResolver implements PermissionResolver
{
    public function can(?Authenticatable $user, string $node): bool
    {
        return Gate::forUser($user)->allows($node);
    }

    public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
    {
        $gate = Gate::forUser($user);

        if (is_object($record)) {
            $policy = $gate->getPolicyFor($record);

            if ($policy !== null && method_exists($policy, $action)) {
                return $gate->allows($action, $record);
            }
        }

        return $gate->has($action) ? $gate->allows($action, $record) : true;
    }
}
