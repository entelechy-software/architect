<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Governance;

use Entelechy\Architect\Access\Governance\Events\GovernanceActionBlocked;
use Entelechy\Architect\Access\Governance\Events\GovernanceViolationReported;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The governance policies in force: those in `config('architect.governance.policies')` plus any added with `define()`
 * (code wins for the same name). Tables ask it before every action; see GovernancePolicy for what a policy can say.
 */
final class GovernanceRegistry
{
    /** @var array<string, GovernancePolicy> */
    private array $defined = [];

    /** @var array<string, GovernancePolicy>|null */
    private ?array $resolved = null;

    /** @param  GovernancePolicy|array<string, mixed>|null  $policy */
    public function define(string|GovernancePolicy $name, GovernancePolicy|array|null $policy = null): void
    {
        if ($name instanceof GovernancePolicy) {
            $policy = $name;
            $name = $policy->name;
        } elseif (is_array($policy)) {
            $policy = GovernancePolicy::fromConfig($name, $policy);
        }

        if (! $policy instanceof GovernancePolicy) {
            throw new \InvalidArgumentException('define() takes a GovernancePolicy, or a name and a config array.');
        }

        $this->defined[$name] = $policy;
        $this->resolved = null;
    }

    public function refresh(): void
    {
        $this->resolved = null;
    }

    /** @return array<string, GovernancePolicy> */
    public function all(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $policies = [];
        $config = config('architect.governance.policies', []);

        foreach (is_array($config) ? $config : [] as $name => $entry) {
            if (is_string($name) && preg_match(GovernancePolicy::NAME_PATTERN, $name) === 1 && is_array($entry)) {
                $policies[$name] = GovernancePolicy::fromConfig($name, $entry);
            }
        }

        return $this->resolved = [...$policies, ...$this->defined];
    }

    public function isEmpty(): bool
    {
        return $this->all() === [];
    }

    /** @return list<string> */
    public function problems(): array
    {
        $config = config('architect.governance.policies', []);
        $problems = [];

        if (! is_array($config)) {
            return ['architect.governance.policies must be an array of named policies.'];
        }

        foreach ($config as $name => $entry) {
            if (! is_string($name) || preg_match(GovernancePolicy::NAME_PATTERN, $name) !== 1) {
                $problems[] = 'architect.governance.policies has an entry whose name is not valid (letters, digits, spaces and - _ . :) and is ignored.';
            } elseif (! is_array($entry)) {
                $problems[] = "architect.governance.policies.{$name} must be an array and is ignored.";
            }
        }

        foreach ($this->all() as $policy) {
            array_push($problems, ...$policy->problems());
        }

        return $problems;
    }

    /**
     * What the policies say about an action. `$probe` asks without side effects, as when a button is being drawn: nothing is
     * dispatched or logged, and report-only policies are not consulted.
     */
    public function decide(GovernanceContext $context, bool $probe = false): GovernanceDecision
    {
        foreach ($this->all() as $name => $policy) {
            if (! $policy->covers($context->action) || $policy->exempts($context)) {
                continue;
            }

            $message = $policy->violation($context);

            if ($message === null) {
                continue;
            }

            if ($policy->isReportOnly()) {
                if (! $probe) {
                    event(new GovernanceViolationReported($context, $name, $message));
                    Log::warning("Governance policy '{$name}' would have blocked {$context->action}: {$message}");
                }

                continue;
            }

            if (! $probe) {
                event(new GovernanceActionBlocked($context, $name, $message));
            }

            return GovernanceDecision::block($name, $message);
        }

        return GovernanceDecision::allow();
    }

    /**
     * Whether an action on a table is allowed, without side effects: for deciding which buttons to draw.
     */
    public function allows(?Authenticatable $user, ArchitectTableDefinition $definition, string $verb, ?Model $record = null): bool
    {
        return $this->decideFor($user, $definition, $verb, $record, probe: true)->allowed;
    }

    /** @throws GovernanceException when a policy blocks the action */
    public function authorize(?Authenticatable $user, ArchitectTableDefinition $definition, string $verb, ?Model $record = null): void
    {
        $decision = $this->decideFor($user, $definition, $verb, $record, probe: false);

        if (! $decision->allowed) {
            throw new GovernanceException($decision->message ?? 'Blocked by a governance policy.');
        }
    }

    public function decideFor(?Authenticatable $user, ArchitectTableDefinition $definition, string $verb, ?Model $record = null, bool $probe = false): GovernanceDecision
    {
        if ($this->isEmpty()) {
            return GovernanceDecision::allow();
        }

        $resource = self::resourceFor($definition);

        return $this->decide(new GovernanceContext($user, $resource.'.'.$verb, $resource, $verb, $record), $probe);
    }

    /** The resource name a table's actions are filed under: `->resource()` when set, else the model's table name. */
    public static function resourceFor(ArchitectTableDefinition $definition): string
    {
        if ($definition->resource !== null) {
            return $definition->resource;
        }

        /** @var Model $model */
        $model = new (app($definition->dataModelClass)->modelClass());

        return Str::snake(str_replace('.', '_', $model->getTable()));
    }
}
