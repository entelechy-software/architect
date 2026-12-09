<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Approvals;

use Closure;
use Entelechy\Architect\Access\Approvals\Events\ApprovalApproved;
use Entelechy\Architect\Access\Approvals\Events\ApprovalCancelled;
use Entelechy\Architect\Access\Approvals\Events\ApprovalRejected;
use Entelechy\Architect\Access\Approvals\Events\ApprovalRequested;
use Entelechy\Architect\Access\Governance\GovernanceRegistry;
use Entelechy\Architect\Access\Policies\PolicyAuthorizer;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Contracts\ArchitectDataModel;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Permissions\PermissionGate;
use Entelechy\Architect\Table\Permissions\RowPolicy;
use Entelechy\Architect\Webhooks\RecordWebhooks;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Change requests for tables that call `requiresApproval()`.
 *
 * A change that needs approval is not applied. It is stored as a request: what was asked (the submitted values, and what
 * those fields held at the time), by whom, and when. Someone holding the table's approver permission then approves it,
 * which applies it through the table's data model, or rejects it with a reason. The requester can cancel their own request
 * while it is pending. Every decision records who made it and when.
 *
 * Rules the service holds to:
 *   - a record has at most one request awaiting approval at a time;
 *   - the person who asked cannot approve their own request, unless the table allows it;
 *   - a request is not applied if the record has changed since it was made (reject it and ask again);
 *   - approving is itself a governed action (`resource.approve`) and, if the table's policy has an `approve` method, a
 *     policy question about the record.
 */
final class ApprovalService
{
    private ?Closure $identify = null;

    private ?Closure $label = null;

    private bool $applying = false;

    /**
     * Says how a person is told apart, for "who asked" and "who decided". The default is the model and its key. Use this
     * when several people share one account, or when a person is identified some other way.
     *
     * @param  Closure(Authenticatable): string  $identify
     */
    public function identifyUsing(Closure $identify): void
    {
        $this->identify = $identify;
    }

    /**
     * Says what name is shown for a person in the queue. The default is their `name`, else their `email`.
     *
     * @param  Closure(Authenticatable): ?string  $label
     */
    public function labelUsing(Closure $label): void
    {
        $this->label = $label;
    }

    public function identity(?Authenticatable $user): string
    {
        if ($user === null) {
            return 'guest';
        }

        if ($this->identify !== null) {
            return (string) ($this->identify)($user);
        }

        return ($user instanceof Model ? $user->getMorphClass() : $user::class).':'.$user->getAuthIdentifier();
    }

    /** A name to show for a person. */
    public function labelFor(?Authenticatable $user): ?string
    {
        if ($user === null) {
            return null;
        }

        $label = $this->label !== null ? ($this->label)($user) : (data_get($user, 'name') ?? data_get($user, 'email'));

        return is_scalar($label) && (string) $label !== '' ? mb_substr((string) $label, 0, 255) : null;
    }

    // ---- putting changes forward -------------------------------------------------------------------------------

    /**
     * Holds a change for approval when the table asks for it. Returns the request, or null when the change should go
     * ahead as normal (the table does not hold this kind of change, or its `when` says this one is fine).
     *
     * @param  string  $definitionClass  the table definition class (ProvidesTableDefinition)
     * @param  'create'|'update'|'delete'|'archive'|'restore'|string  $action
     * @param  array<string, mixed>  $changes  the submitted values (create and update)
     *
     * @throws ApprovalException when the record already has a request waiting
     */
    public function hold(string $definitionClass, ArchitectTableDefinition $definition, ArchitectDataModel $dataModel, ?Authenticatable $user, string $action, ?int $recordId = null, array $changes = [], ?string $reason = null): ?ApprovalRequest
    {
        $approval = $definition->approval;

        if ($this->applying || $approval === null || ! $approval->covers($action)) {
            return null;
        }

        $current = $recordId !== null ? RowPolicy::find($dataModel->modelClass(), $recordId) : null;

        if ($recordId !== null && $current === null) {
            throw new ApprovalException(__('architect::architect.approval_record_missing'));
        }

        if (! $this->needsApproval($approval, $dataModel, $user, $action, $current, $changes, $definitionClass)) {
            return null;
        }

        if ($recordId !== null && $this->pendingFor($definitionClass, $recordId) !== null) {
            throw new ApprovalException(__('architect::architect.approval_change_already_pending'));
        }

        return $this->store($definitionClass, $dataModel, $user, $action, $current, $changes, $reason);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function needsApproval(TableApproval $approval, ArchitectDataModel $dataModel, ?Authenticatable $user, string $action, ?Model $current, array $changes, string $definitionClass): bool
    {
        if (! $approval->when instanceof Closure) {
            return $approval->when;
        }

        $modelClass = $dataModel->modelClass();
        $subject = $current !== null ? clone $current : new $modelClass;

        if ($action === 'create' || $action === 'update') {
            $subject->forceFill($changes);
        }

        try {
            return (bool) ($approval->when)($subject, new ApprovalContext($user, $action, $current, $changes, $definitionClass));
        } catch (\Throwable $e) {
            // A rule that fails cannot be taken to mean "no approval needed".
            report($e);

            return true;
        }
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function store(string $definitionClass, ArchitectDataModel $dataModel, ?Authenticatable $user, string $action, ?Model $current, array $changes, ?string $reason): ApprovalRequest
    {
        $original = null;

        if ($current !== null && $changes !== []) {
            $form = $dataModel->forForm((int) $current->getKey());
            $original = $form !== null ? array_intersect_key($form, $changes) : null;
        }

        try {
            $payload = $changes === [] ? null : json_decode(json_encode($changes, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ApprovalException(__('architect::architect.approval_values_cannot_be_held'));
        }

        $updated = $current?->getAttribute('updated_at');

        $request = ApprovalRequest::query()->create([
            'definition_class' => $definitionClass,
            'action' => $action,
            'record_id' => $current?->getKey(),
            'record_label' => $this->recordLabel($current ?? $changes),
            'record_version' => $updated !== null ? (string) $updated : null,
            'payload' => $payload,
            'original' => $original,
            'reason' => $reason !== null && $reason !== '' ? $reason : null,
            'status' => ApprovalRequest::PENDING,
            'requested_by' => $this->identity($user),
            'requested_by_label' => $this->labelFor($user),
        ]);

        event(new ApprovalRequested($request));

        return $request;
    }

    // ---- deciding ----------------------------------------------------------------------------------------------

    /**
     * Why this person may not approve the request, or null when they may. Without side effects: it is what decides
     * whether an Approve button is drawn.
     */
    public function whyNotApprove(?Authenticatable $user, ApprovalRequest $request, bool $probe = true): ?string
    {
        $definition = $this->definitionFor($request);

        if ($definition === null || $definition->approval === null) {
            return __('architect::architect.approval_table_no_longer_requires_approval');
        }

        if ($user === null) {
            return __('architect::architect.approval_sign_in_to_approve');
        }

        if (! app(PermissionGate::class)->userCan($user, $definition->approval->approverPermission)) {
            return __('architect::architect.approval_not_approver');
        }

        if (! $definition->approval->selfApproval && $request->requested_by === $this->identity($user)) {
            return __('architect::architect.approval_self_approval_not_allowed');
        }

        $record = $this->recordOf($request, $definition);

        if ($request->record_id !== null && $request->action !== 'create' && $record === null) {
            return __('architect::architect.approval_record_unavailable');
        }

        $registry = app(GovernanceRegistry::class);

        if (! $registry->isEmpty()) {
            $decision = $registry->decideFor($user, $definition, 'approve', $record, probe: $probe);

            if (! $decision->allowed) {
                return $decision->message;
            }
        }

        if ($record !== null && $definition->policy !== null) {
            $authorizer = new PolicyAuthorizer($definition->policy, $record::class);

            if ($authorizer->defines('approve')) {
                $response = $authorizer->inspect($user, 'approve', $record);

                if ($response->denied()) {
                    return $response->message() ?: __('architect::architect.approval_policy_denied');
                }
            }
        }

        return null;
    }

    /**
     * Approves a request and applies it. Nothing is applied, and the request stays pending, if it cannot be.
     *
     * @throws ApprovalException
     */
    public function approve(ApprovalRequest $request, ?Authenticatable $user, ?string $note = null): ApprovalRequest
    {
        $why = $this->whyNotApprove($user, $request, probe: false);

        if ($why !== null) {
            throw new ApprovalException($why);
        }

        $definition = $this->definitionFor($request) ?? throw new ApprovalException(__('architect::architect.approval_table_missing'));
        $dataModel = app($definition->dataModelClass);

        $this->guardUnchanged($request, $dataModel);

        DB::connection($request->getConnectionName())->transaction(function () use ($request, $user, $note, $dataModel): void {
            $claimed = ApprovalRequest::query()->whereKey($request->getKey())->where('status', ApprovalRequest::PENDING)->update([
                'status' => ApprovalRequest::APPROVED,
                'decided_by' => $this->identity($user),
                'decided_by_label' => $this->labelFor($user),
                'decided_at' => now(),
                'decision_note' => $this->clean($note),
                'updated_at' => now(),
            ]);

            if ($claimed !== 1) {
                throw new ApprovalException(__('architect::architect.approval_request_already_decided'));
            }

            $this->applying = true;

            try {
                $this->apply($request, $dataModel, $user);
            } finally {
                $this->applying = false;
            }
        });

        $request->refresh();
        event(new ApprovalApproved($request));

        return $request;
    }

    /**
     * @throws ApprovalException
     */
    public function reject(ApprovalRequest $request, ?Authenticatable $user, ?string $note = null): ApprovalRequest
    {
        $definition = $this->definitionFor($request);

        if ($user === null || ($definition?->approval !== null && ! app(PermissionGate::class)->userCan($user, $definition->approval->approverPermission))) {
            throw new ApprovalException(__('architect::architect.approval_not_approver'));
        }

        if ($definition?->approval?->rejectionNeedsReason === true && $this->clean($note) === null) {
            throw new ApprovalException(__('architect::architect.approval_rejection_reason_required'));
        }

        return $this->close($request, ApprovalRequest::REJECTED, $user, $note, new ApprovalRejected($request));
    }

    /**
     * Withdraws a request. Only the person who asked can.
     *
     * @throws ApprovalException
     */
    public function cancel(ApprovalRequest $request, ?Authenticatable $user): ApprovalRequest
    {
        if ($request->requested_by !== $this->identity($user)) {
            throw new ApprovalException(__('architect::architect.approval_cancel_requester_only'));
        }

        return $this->close($request, ApprovalRequest::CANCELLED, $user, null, new ApprovalCancelled($request));
    }

    private function close(ApprovalRequest $request, string $status, ?Authenticatable $user, ?string $note, object $event): ApprovalRequest
    {
        $claimed = ApprovalRequest::query()->whereKey($request->getKey())->where('status', ApprovalRequest::PENDING)->update([
            'status' => $status,
            'decided_by' => $this->identity($user),
            'decided_by_label' => $this->labelFor($user),
            'decided_at' => now(),
            'decision_note' => $this->clean($note),
            'updated_at' => now(),
        ]);

        if ($claimed !== 1) {
            throw new ApprovalException(__('architect::architect.approval_request_already_decided'));
        }

        $request->refresh();
        event($event);

        return $request;
    }

    /**
     * A request is only applied to the record it was asked about: when that has been changed since, the change asked for
     * may no longer be what anyone meant.
     */
    private function guardUnchanged(ApprovalRequest $request, ArchitectDataModel $dataModel): void
    {
        if ($request->action === 'create') {
            return;
        }

        $record = RowPolicy::find($dataModel->modelClass(), (int) $request->record_id);

        if ($record === null) {
            throw new ApprovalException(__('architect::architect.approval_record_missing_reject'));
        }

        $now = $record->getAttribute('updated_at');

        if ($request->record_version !== null && $now !== null && (string) $now !== $request->record_version) {
            throw new ApprovalException(__('architect::architect.approval_record_changed'));
        }
    }

    private function apply(ApprovalRequest $request, ArchitectDataModel $dataModel, ?Authenticatable $approver): void
    {
        $payload = $request->payload ?? [];
        $id = (int) $request->record_id;
        $definition = $this->definitionFor($request);
        $webhooks = app(RecordWebhooks::class);
        $type = match ($request->action) {
            'create' => 'created',
            'update' => 'updated',
            'delete' => 'deleted',
            'archive' => 'archived',
            default => 'restored',
        };
        $snapshot = $definition !== null && in_array($type, ['deleted', 'archived'], true) ? $webhooks->snapshot($definition, $request->definition_class, $dataModel, $type, $id) : null;

        match ($request->action) {
            'create' => $request->forceFill(['record_id' => $dataModel->create($payload)])->save(),
            'update' => $dataModel->modify($id, $payload),
            'delete' => $dataModel->delete($id, $request->reason),
            'archive' => $dataModel->archive($id, $request->reason),
            'restore' => $dataModel->restore($id),
            default => throw new ApprovalException(__('architect::architect.approval_action_not_applicable', ['action' => $request->action])),
        };

        if ($definition !== null) {
            $webhooks->record($definition, $request->definition_class, $dataModel, $type, $request->record_id, $approver, $payload, $snapshot, ['approved_request' => $request->id]);
        }
    }

    // ---- looking ----------------------------------------------------------------------------------------------

    /** @return Collection<int, ApprovalRequest> newest first */
    public function pending(string $definitionClass): Collection
    {
        return ApprovalRequest::query()->where('definition_class', $definitionClass)->where('status', ApprovalRequest::PENDING)->orderByDesc('id')->get();
    }

    /** @return Collection<int, ApprovalRequest> newest decision first */
    public function recent(string $definitionClass, int $limit = 5): Collection
    {
        return ApprovalRequest::query()->where('definition_class', $definitionClass)->where('status', '!=', ApprovalRequest::PENDING)->orderByDesc('decided_at')->orderByDesc('id')->limit($limit)->get();
    }

    public function pendingFor(string $definitionClass, int $recordId): ?ApprovalRequest
    {
        return ApprovalRequest::query()->where('definition_class', $definitionClass)->where('record_id', $recordId)->where('status', ApprovalRequest::PENDING)->first();
    }

    /**
     * The pending requests for a page of records, by record id.
     *
     * @param  list<int>  $recordIds
     * @return array<int, ApprovalRequest>
     */
    public function pendingForRecords(string $definitionClass, array $recordIds): array
    {
        if ($recordIds === []) {
            return [];
        }

        return ApprovalRequest::query()
            ->where('definition_class', $definitionClass)
            ->whereIn('record_id', $recordIds)
            ->where('status', ApprovalRequest::PENDING)
            ->get()
            ->keyBy(fn (ApprovalRequest $request): int => (int) $request->record_id)
            ->all();
    }

    public function definitionFor(ApprovalRequest $request): ?ArchitectTableDefinition
    {
        $class = $request->definition_class;

        return class_exists($class) && is_subclass_of($class, ProvidesTableDefinition::class) ? $class::definition() : null;
    }

    private function recordOf(ApprovalRequest $request, ArchitectTableDefinition $definition): ?Model
    {
        return $request->record_id === null ? null : RowPolicy::find(app($definition->dataModelClass)->modelClass(), (int) $request->record_id);
    }

    /** @param  Model|array<string, mixed>  $source */
    private function recordLabel(Model|array $source): ?string
    {
        $get = fn (string $key): mixed => $source instanceof Model ? $source->getAttribute($key) : ($source[$key] ?? null);

        foreach (['name', 'title', 'label', 'reference', 'subject', 'email'] as $key) {
            $value = $get($key);

            if (is_scalar($value) && (string) $value !== '') {
                return mb_substr((string) $value, 0, 255);
            }
        }

        return $source instanceof Model && $source->getKey() !== null ? '#'.$source->getKey() : null;
    }

    private function clean(?string $note): ?string
    {
        $note = $note !== null ? trim($note) : '';

        return $note === '' ? null : $note;
    }
}
