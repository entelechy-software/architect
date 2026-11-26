<?php

declare(strict_types=1);

namespace Entelechy\Architect\Table\Permissions;

use Entelechy\Architect\Access\Governance\GovernanceRegistry;
use Entelechy\Architect\Access\Policies\PolicyAuthorizer;
use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Contracts\ArchitectDataModel;
use Entelechy\Architect\Table\PermissionMap;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Enforces Layers 1, 2, and 3 of the Architect permission model on every
 * TableBuilder engine entry point.
 *
 * Module authors have no opt-out: the engine instantiates this gate
 * with the active definition and calls assertCan{Read,Create,Modify,Remove}
 * before any data operation. A failure throws AuthorizationException
 * (HTTP 403) without revealing whether the record exists.
 */
final readonly class PermissionGate
{
    public function __construct(private PermissionResolver $engine) {}

    public function assertCanRead(?Authenticatable $user, ArchitectTableDefinition $def): void
    {
        $this->require($user, $def->permissions->read);
        $this->requirePolicy($user, $def, 'viewAny');
        app(GovernanceRegistry::class)->authorize($user, $def, 'view');
    }

    public function assertCanCreate(?Authenticatable $user, ArchitectTableDefinition $def): void
    {
        $this->require($user, $def->permissions->create);
        $this->requirePolicy($user, $def, 'create');
        app(GovernanceRegistry::class)->authorize($user, $def, 'create');
    }

    /**
     * Whether governance policies allow a kind of action on the table, asked without a record and without side effects:
     * for deciding which buttons to draw. The action itself is still checked when it happens.
     */
    public function governanceAllows(?Authenticatable $user, ArchitectTableDefinition $def, string $verb): bool
    {
        return app(GovernanceRegistry::class)->allows($user, $def, $verb);
    }

    /**
     * Refuses unless governance policies allow a verb (export, a bulk or row action's key, ...) on the table, optionally for
     * one record.
     *
     * @throws AuthorizationException
     */
    public function assertGoverned(?Authenticatable $user, ArchitectTableDefinition $def, string $verb, ?ArchitectDataModel $dataModel = null, ?int $recordId = null): void
    {
        $registry = app(GovernanceRegistry::class);

        if ($registry->isEmpty()) {
            return;
        }

        $record = $dataModel !== null && $recordId !== null ? RowPolicy::find($dataModel->modelClass(), $recordId) : null;
        $registry->authorize($user, $def, $verb, $record);
    }

    /** Whether the table's policy (if it has one) allows an ability that needs no record: viewAny or create. */
    public function policyAllows(?Authenticatable $user, ArchitectTableDefinition $def, string $ability): bool
    {
        $authorizer = $this->authorizer($def);

        return $authorizer === null || $authorizer->allows($user, $ability);
    }

    public function assertCanModify(?Authenticatable $user, ArchitectTableDefinition $def): void
    {
        $this->require($user, $def->permissions->modify);
    }

    public function assertCanRemove(?Authenticatable $user, ArchitectTableDefinition $def): void
    {
        $this->require($user, $def->permissions->remove);
    }

    /**
     * Layer 3 (data scope) gate. Combines the action's node check, the table policy's answer for the record and
     * the data model's per-record canActOn() decision.
     */
    public function assertCanActOnRecord(
        ?Authenticatable $user,
        ArchitectTableDefinition $def,
        ArchitectDataModel $dataModel,
        string $action,
        int $recordId,
        ?string $policyAbility = null,
        ?string $verb = null,
    ): void {
        $node = $this->nodeForAction($def->permissions, $action);
        $this->require($user, $node);

        // `$policyAbility` asks the policy a different question than the action implies (restore, for a bulk restore).
        $policyAbility === null
            ? $this->requirePolicyOnRecord($user, $def, $dataModel, $action, $recordId)
            : $this->assertAbilityOnRecord($user, $def, $dataModel, $policyAbility, $recordId);

        $this->assertGoverned($user, $def, $verb ?? match ($action) {
            'read' => 'view',
            'modify' => 'update',
            default => 'delete',
        }, $dataModel, $recordId);

        // Per-record (Layer 3) check only applies when there is an authenticated
        // Eloquent user to scope against. When $user is null or not an Eloquent
        // model (e.g. unauthenticated demos using AllowAllPermissionResolver),
        // the L2 node check above is sufficient.
        if ($user instanceof Model && ! $dataModel->canActOn($user, $recordId)) {
            throw new AuthorizationException('Not authorised.');
        }
    }

    /** The permission node a bulk action needs when it declares none: archive and delete remove, restore modifies, export and copy read. */
    public function bulkNode(ArchitectTableDefinition $def, string $key): string
    {
        return match ($key) {
            'archive', 'delete' => $def->permissions->remove,
            'restore' => $def->permissions->modify,
            'export', 'copy' => $def->permissions->read,
            default => $def->permissions->modify,
        };
    }

    public function userCan(?Authenticatable $user, string $node): bool
    {
        // A table gated by a policy alone has no nodes; an empty node is satisfied.
        return $node === '' || $this->engine->can($user, $node);
    }

    private function nodeForAction(PermissionMap $perms, string $action): string
    {
        return match ($action) {
            'read' => $perms->read,
            'create' => $perms->create,
            'modify' => $perms->modify,
            'remove' => $perms->remove,
            default => throw new \InvalidArgumentException("Unknown action '{$action}'"),
        };
    }

    private function require(?Authenticatable $user, string $node): void
    {
        if ($node !== '' && ! $this->engine->can($user, $node)) {
            throw new AuthorizationException("Missing permission: {$node}");
        }
    }

    private function authorizer(ArchitectTableDefinition $def, ?ArchitectDataModel $dataModel = null): ?PolicyAuthorizer
    {
        if ($def->policy === null) {
            return null;
        }

        $dataModel ??= app($def->dataModelClass);
        $authorizer = new PolicyAuthorizer($def->policy, $dataModel->modelClass());
        $authorizer->ensureExists();

        return $authorizer;
    }

    private function requirePolicy(?Authenticatable $user, ArchitectTableDefinition $def, string $ability): void
    {
        $response = $this->authorizer($def)?->inspect($user, $ability);

        if ($response !== null && $response->denied()) {
            throw new AuthorizationException($response->message() ?: "Not authorised: {$ability}");
        }
    }

    /** The per-record half of a policy-gated table: the record is loaded, and the policy asked about it. */
    private function requirePolicyOnRecord(?Authenticatable $user, ArchitectTableDefinition $def, ArchitectDataModel $dataModel, string $action, int $recordId): void
    {
        $ability = match ($action) {
            'read' => 'view',
            'modify' => 'update',
            'remove' => 'delete',
            default => $action,
        };

        $this->assertAbilityOnRecord($user, $def, $dataModel, $ability, $recordId);
    }

    /**
     * Refuses unless the table's policy allows a record ability (a row action's `approve`, say). Does nothing for a table
     * without a policy.
     *
     * @throws AuthorizationException
     */
    public function assertAbilityOnRecord(?Authenticatable $user, ArchitectTableDefinition $def, ArchitectDataModel $dataModel, string $ability, int $recordId): void
    {
        $authorizer = $this->authorizer($def, $dataModel);

        if ($authorizer === null) {
            return;
        }

        $record = RowPolicy::find($dataModel->modelClass(), $recordId);

        // A record that cannot be found is refused, the same answer as one the policy refuses: it does not say which.
        if ($record === null) {
            throw new AuthorizationException('Not authorised.');
        }

        $response = $authorizer->inspect($user, $ability, $record);

        if ($response->denied()) {
            throw new AuthorizationException($response->message() ?: 'Not authorised.');
        }
    }
}
