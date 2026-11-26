<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Policies;

use Illuminate\Auth\Access\Gate;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Asks a Laravel policy on a table's behalf, through Laravel's own Gate.
 *
 * A copy of the application's Gate is used, with the table's policy added for its model, so the application's `Gate::before()`
 * and `after()` hooks (a super-admin rule, say), its guest handling, `Response` messages and `before()` methods on the policy
 * all apply exactly as they do for `$user->can()`; the table's policy is only added to the copy, never registered globally.
 *
 * Table abilities and the policy methods they call:
 *
 *   open the table, list rows   viewAny($user)
 *   New record                  create($user)
 *   open one record             view($user, $record)   (viewAny when the policy has no view method)
 *   edit                        update($user, $record)
 *   delete, archive             delete($user, $record)
 *   restore                     restore($user, $record)   (update when the policy has no restore method)
 *
 * A method the policy does not have is a refusal.
 */
final class PolicyAuthorizer
{
    /** @param  class-string<Model>  $modelClass */
    public function __construct(private readonly TablePolicy $policy, private readonly string $modelClass) {}

    /**
     * Whether the user may do an ability. `$record` is the model for a per-record ability and omitted for viewAny and create.
     */
    public function allows(?Authenticatable $user, string $ability, ?Model $record = null): bool
    {
        return $this->inspect($user, $ability, $record)->allowed();
    }

    public function inspect(?Authenticatable $user, string $ability, ?Model $record = null): Response
    {
        $gate = $this->gate($user);

        // A record ability falls back to the list-level one when the policy has no method of its own.
        $ability = $this->resolveAbility($gate, $ability, $record);

        return $gate->inspect($ability, $record ?? $this->modelClass);
    }

    /** Whether the policy defines a method for an ability, so a table knows which row buttons to ask about. */
    public function defines(string $ability): bool
    {
        $policy = $this->gate(null)->getPolicyFor($this->modelClass);

        return $policy !== null && method_exists($policy, $ability);
    }

    /** @throws LogicException when no policy can be found */
    public function ensureExists(): void
    {
        if ($this->gate(null)->getPolicyFor($this->modelClass) === null) {
            throw new LogicException("No Laravel policy found for {$this->modelClass}. Pass one to TableBuilder::policy(), or register it with Gate::policy() or by the naming convention.");
        }
    }

    private function resolveAbility(GateContract $gate, string $ability, ?Model $record): string
    {
        $policy = $gate->getPolicyFor($this->modelClass);

        if ($policy === null || method_exists($policy, $ability)) {
            return $ability;
        }

        return match ($ability) {
            'view' => 'viewAny',
            'restore' => 'update',
            default => $ability,
        };
    }

    private function gate(?Authenticatable $user): GateContract
    {
        /** @var GateContract $gate */
        $gate = app(GateContract::class);

        if ($gate instanceof Gate) {
            $gate = clone $gate;
        }

        if ($this->policy->class !== null) {
            if (! class_exists($this->policy->class)) {
                throw new LogicException("TableBuilder::policy(): class {$this->policy->class} does not exist.");
            }

            $gate->policy($this->modelClass, $this->policy->class);
        }

        return $gate->forUser($user);
    }
}
