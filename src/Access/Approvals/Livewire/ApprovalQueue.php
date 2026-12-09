<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Approvals\Livewire;

use Entelechy\Architect\Access\Approvals\ApprovalException;
use Entelechy\Architect\Access\Approvals\ApprovalRequest;
use Entelechy\Architect\Access\Approvals\ApprovalService;
use Entelechy\Architect\Support\ArchitectUser;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Permissions\PermissionGate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The approval queue of one table: what is waiting for a decision, and what was decided lately.
 *
 * Approvers (those holding the table's approver permission) see every request and can approve or reject it; everyone
 * else who can read the table sees only the requests they made, which they can cancel. The table shows it above its rows
 * when it uses `requiresApproval()`; it can also be placed on its own:
 *
 *   <livewire:architect-approvals :definition-class="\App\Tables\ExpensesTable::class" />
 */
class ApprovalQueue extends Component
{
    /** @var string a class implementing ProvidesTableDefinition */
    #[Locked]
    public string $definitionClass = '';

    public ?int $rejecting = null;

    public string $note = '';

    public ?string $error = null;

    public ?string $message = null;

    public function mount(string $definitionClass): void
    {
        $this->definitionClass = $definitionClass;
        app(PermissionGate::class)->assertCanRead(ArchitectUser::current(), $this->definition());
    }

    #[On('architect:approvals-changed')]
    public function refresh(string $instanceKey = ''): void
    {
        if ($instanceKey !== '' && $instanceKey !== md5($this->definitionClass)) {
            $this->skipRender();
        }
    }

    public function approve(int $id): void
    {
        $this->decide(fn (ApprovalRequest $request) => app(ApprovalService::class)->approve($request, ArchitectUser::current(), null), __('architect::architect.approval_approved_and_applied'), $id);
    }

    public function startReject(int $id): void
    {
        $this->rejecting = $id;
        $this->note = '';
        $this->error = null;
    }

    public function cancelReject(): void
    {
        $this->rejecting = null;
        $this->note = '';
        $this->error = null;
    }

    public function reject(): void
    {
        $id = $this->rejecting;

        if ($id === null) {
            return;
        }

        $this->decide(fn (ApprovalRequest $request) => app(ApprovalService::class)->reject($request, ArchitectUser::current(), $this->note), __('architect::architect.approval_rejected'), $id);
    }

    public function cancel(int $id): void
    {
        $this->decide(fn (ApprovalRequest $request) => app(ApprovalService::class)->cancel($request, ArchitectUser::current()), __('architect::architect.approval_request_cancelled'), $id);
    }

    /** @param  callable(ApprovalRequest): mixed  $act */
    private function decide(callable $act, string $done, int $id): void
    {
        $this->message = null;
        $this->error = null;
        app(PermissionGate::class)->assertCanRead(ArchitectUser::current(), $this->definition());

        // The id must belong to this table's queue: a request for another table is not reachable from here.
        $request = ApprovalRequest::query()->where('definition_class', $this->definitionClass)->find($id);

        if ($request === null) {
            $this->error = __('architect::architect.approval_request_missing');

            return;
        }

        try {
            $act($request);
        } catch (ApprovalException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->message = $done;
        $this->rejecting = null;
        $this->note = '';
        $this->dispatch('architect:refresh', instanceKey: md5($this->definitionClass));
    }

    public function render(): View
    {
        $definition = $this->definition();
        $service = app(ApprovalService::class);
        $user = ArchitectUser::current();
        $me = $service->identity($user);
        $approval = $definition->approval;
        $isApprover = $approval !== null && app(PermissionGate::class)->userCan($user, $approval->approverPermission);
        $labels = [];

        foreach ($definition->columns as $column) {
            $labels[$column->getEditKey()] = $column->getLabel();
        }

        $visible = fn (ApprovalRequest $request): bool => $isApprover || $request->requested_by === $me;

        $pending = $service->pending($this->definitionClass)->filter($visible)->map(function (ApprovalRequest $request) use ($service, $user, $me, $labels, $isApprover): array {
            $why = $service->whyNotApprove($user, $request);

            return [
                'request' => $request,
                'changes' => $this->changes($request, $labels),
                'canApprove' => $why === null,
                'why' => $why,
                'canReject' => $isApprover,
                'canCancel' => $request->requested_by === $me,
            ];
        })->values();

        return view('architect::approvals.queue', [
            'definition' => $definition,
            'pending' => $pending,
            'recent' => $service->recent($this->definitionClass)->filter($visible)->values(),
            'isApprover' => $isApprover,
            'needsReason' => $approval?->rejectionNeedsReason === true,
        ]);
    }

    /**
     * What a request changes, field by field.
     *
     * @param  array<string, string>  $labels
     * @return list<array{field: string, from: string, to: string}>
     */
    private function changes(ApprovalRequest $request, array $labels): array
    {
        $rows = [];

        foreach ($request->payload ?? [] as $field => $value) {
            // An edit form submits every field; only the ones that differ are a change.
            if ($request->action !== 'create' && array_key_exists($field, $request->original ?? []) && $this->show($request->original[$field]) === $this->show($value)) {
                continue;
            }

            $rows[] = [
                'field' => $labels[$field] ?? (string) $field,
                'from' => $request->action === 'create' ? '' : $this->show($request->original[$field] ?? null),
                'to' => $this->show($value),
            ];
        }

        return $rows;
    }

    private function show(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        return is_scalar($value) ? (string) $value : (string) json_encode($value);
    }

    private function definition(): ArchitectTableDefinition
    {
        $class = $this->definitionClass;

        if (! class_exists($class) || ! is_subclass_of($class, ProvidesTableDefinition::class)) {
            throw new \LogicException("ApprovalQueue: '{$class}' must implement ".ProvidesTableDefinition::class);
        }

        return $class::definition();
    }
}
