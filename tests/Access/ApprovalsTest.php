<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Access;

use Entelechy\Architect\Access\AccessNotifications;
use Entelechy\Architect\Access\Approvals\ApprovalContext;
use Entelechy\Architect\Access\Approvals\ApprovalException;
use Entelechy\Architect\Access\Approvals\ApprovalRequest;
use Entelechy\Architect\Access\Approvals\ApprovalService;
use Entelechy\Architect\Access\Approvals\Events\ApprovalApproved;
use Entelechy\Architect\Access\Approvals\Events\ApprovalCancelled;
use Entelechy\Architect\Access\Approvals\Events\ApprovalRejected;
use Entelechy\Architect\Access\Approvals\Events\ApprovalRequested;
use Entelechy\Architect\Access\Approvals\Livewire\ApprovalQueue;
use Entelechy\Architect\Access\Approvals\TableApproval;
use Entelechy\Architect\Access\Governance\GovernancePolicy;
use Entelechy\Architect\Access\Governance\GovernanceRegistry;
use Entelechy\Architect\Access\Roles\RolePermissionResolver;
use Entelechy\Architect\Architect;
use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Notifications\TriggerRegistry;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Import\ImportProcessor;
use Entelechy\Architect\Table\Livewire\Engine;
use Entelechy\Architect\Table\Livewire\FormPanel;
use Entelechy\Architect\Table\Permissions\RowPolicy;
use Entelechy\Architect\Tests\Fixtures\Access\AccUser;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrder;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrderModel;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrderTable;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Livewire\Livewire;

final class ApprovalsTest extends AccessTestCase
{
    private AccUser $clerk;

    private AccUser $manager;

    private AccUser $other;

    protected function setUp(): void
    {
        parent::setUp();

        app('translator')->addLines([
            'architect.approval_record_missing' => 'That record no longer exists.',
            'architect.approval_record_unavailable' => 'The record no longer exists.',
            'architect.approval_change_already_pending' => 'This record already has a change waiting for approval. It can be changed again once that is decided.',
            'architect.approval_values_cannot_be_held' => 'These values cannot be held for approval.',
            'architect.approval_table_no_longer_requires_approval' => 'This table no longer asks for approval. Cancel the request.',
            'architect.approval_sign_in_to_approve' => 'Sign in to approve.',
            'architect.approval_not_approver' => 'You are not an approver for this table.',
            'architect.approval_self_approval_not_allowed' => 'You asked for this change, so someone else has to approve it.',
            'architect.approval_policy_denied' => 'The table policy does not let you approve this.',
            'architect.approval_table_missing' => 'This table no longer exists.',
            'architect.approval_request_already_decided' => 'This request has already been decided.',
            'architect.approval_rejection_reason_required' => 'Say why it is being rejected, so the person who asked knows.',
            'architect.approval_cancel_requester_only' => 'Only the person who asked can cancel this request.',
            'architect.approval_record_missing_reject' => 'The record no longer exists. Reject this request.',
            'architect.approval_record_changed' => 'The record has changed since this was asked. Reject it, and ask again against the new version.',
            'architect.approval_action_not_applicable' => "Cannot apply a ':action' request.",
            'architect.approval_approved_and_applied' => 'Approved, and applied.',
            'architect.approval_rejected' => 'Rejected.',
            'architect.approval_request_cancelled' => 'Request cancelled.',
            'architect.approval_request_missing' => 'That request no longer exists.',
            'architect.table_approval_sent' => 'Sent for approval: it will take effect once someone approves it.',
            'architect.bulk_archive_success' => 'Archived :count record(s).',
            'architect.table_clone_approval_blocked' => 'This table holds new records for approval, so a record cannot be cloned. Create it from the form instead.',
        ], 'en', 'architect');

        Schema::create('gov_orders', function ($table): void {
            $table->id();
            $table->string('name');
            $table->integer('amount')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        GovOrder::create(['name' => 'Small', 'amount' => 10]);
        GovOrder::create(['name' => 'Large', 'amount' => 500]);

        $this->roles([
            'clerk' => ['permissions' => ['orders.read', 'orders.create', 'orders.modify', 'orders.remove']],
            'manager' => ['inherits' => ['clerk'], 'permissions' => ['orders.approve']],
        ]);
        config(['architect.permissions.resolver' => RolePermissionResolver::class]);
        $this->app->forgetInstance(PermissionResolver::class);

        $this->clerk = $this->user(['name' => 'Clara Clerk', 'role' => 'clerk']);
        $this->manager = $this->user(['name' => 'Max Manager', 'role' => 'manager']);
        $this->other = $this->user(['name' => 'Olly Other', 'role' => 'manager']);
    }

    private function service(): ApprovalService
    {
        return app(ApprovalService::class);
    }

    private function model(): GovOrderModel
    {
        return app(GovOrderModel::class);
    }

    /** @param  array<string, mixed>  $changes */
    private function hold(string $table, string $action, ?int $id = null, array $changes = [], ?AccUser $as = null, ?string $reason = null): ?ApprovalRequest
    {
        return $this->service()->hold($table, $table::definition(), $this->model(), $as ?? $this->clerk, $action, $id, $changes, $reason);
    }

    private function request(string $table = ApproveLargeTable::class, string $action = 'update', ?int $id = 1, array $changes = ['name' => 'Renamed', 'amount' => 900]): ApprovalRequest
    {
        return $this->hold($table, $action, $id, $changes) ?? $this->fail('expected the change to be held');
    }

    // ---- what is held ---------------------------------------------------------------------------------------------

    public function test_when_decides_per_change_and_sees_the_proposed_values(): void
    {
        $seen = [];
        ApproveLargeTable::$spy = function (Model $subject, ApprovalContext $c) use (&$seen): void {
            $seen[] = [$c->action, $subject->amount, $subject->exists, $c->current?->amount, $c->changed('amount')];
        };

        $this->assertNull($this->hold(ApproveLargeTable::class, 'update', 1, ['name' => 'Small', 'amount' => 50]), 'a small amount is fine');
        $this->assertNotNull($this->hold(ApproveLargeTable::class, 'update', 1, ['name' => 'Small', 'amount' => 5000]), 'a large one is held');
        $this->assertNotNull($this->hold(ApproveLargeTable::class, 'create', null, ['name' => 'New', 'amount' => 900]));
        $this->assertNull($this->hold(ApproveLargeTable::class, 'create', null, ['name' => 'New', 'amount' => 1]));

        ApproveLargeTable::$spy = null;
        $this->assertSame(['update', 50, true, 10, true], $seen[0], 'an update: the record with the new values laid over it');
        $this->assertSame(['create', 900, false, null, true], $seen[2], 'a create: a new unsaved model');
    }

    public function test_when_true_holds_every_kind_the_table_names(): void
    {
        foreach (['create', 'update', 'delete', 'archive', 'restore'] as $action) {
            $id = $action === 'create' ? null : 1;
            $held = $this->hold(ApproveAllTable::class, $action, $id, in_array($action, ['create', 'update'], true) ? ['name' => 'x', 'amount' => 1] : []);
            $this->assertNotNull($held, $action);
            $held->update(['status' => ApprovalRequest::CANCELLED]);
        }
    }

    public function test_only_the_named_kinds_are_held_and_archive_is_a_delete(): void
    {
        $this->assertNull($this->hold(ApproveDeletesOnlyTable::class, 'update', 1, ['name' => 'x', 'amount' => 1]));
        $this->assertNull($this->hold(ApproveDeletesOnlyTable::class, 'create', null, ['name' => 'x', 'amount' => 1]));
        $this->assertNotNull($this->hold(ApproveDeletesOnlyTable::class, 'archive', 1));
        $this->assertNotNull($this->hold(ApproveDeletesOnlyTable::class, 'delete', 2));

        $this->assertSame('delete', TableApproval::kindOf('archive'));
        $this->assertSame('update', TableApproval::kindOf('restore'));
        $this->assertSame('create', TableApproval::kindOf('create'));
    }

    public function test_a_table_without_approval_holds_nothing(): void
    {
        $this->assertNull($this->hold(GovOrderTable::class, 'delete', 1));
        $this->assertSame(0, ApprovalRequest::count());
    }

    public function test_a_rule_that_throws_holds_the_change_rather_than_waving_it_through(): void
    {
        $this->assertNotNull($this->hold(ApproveThrowingTable::class, 'update', 1, ['name' => 'x', 'amount' => 1]));
    }

    public function test_a_record_has_one_request_at_a_time_but_creates_can_be_many(): void
    {
        $this->request(action: 'update', id: 2, changes: ['name' => 'One', 'amount' => 600]);

        try {
            $this->hold(ApproveLargeTable::class, 'update', 2, ['name' => 'Two', 'amount' => 700]);
            $this->fail('refused');
        } catch (ApprovalException $e) {
            $this->assertStringContainsString('already has a change waiting', $e->getMessage());
        }

        try {
            $this->hold(ApproveLargeTable::class, 'delete', 2);
            $this->fail('a delete waits behind the update too');
        } catch (ApprovalException) {
            $this->addToAssertionCount(1);
        }

        $this->assertNotNull($this->hold(ApproveLargeTable::class, 'create', null, ['name' => 'A', 'amount' => 900]));
        $this->assertNotNull($this->hold(ApproveLargeTable::class, 'create', null, ['name' => 'B', 'amount' => 900]));
        $this->assertNotNull($this->hold(ApproveLargeTable::class, 'update', 1, ['name' => 'Other record', 'amount' => 900]), 'another record is free');
    }

    public function test_a_change_to_a_missing_record_is_refused(): void
    {
        $this->expectException(ApprovalException::class);
        $this->hold(ApproveLargeTable::class, 'update', 999, ['name' => 'x', 'amount' => 900]);
    }

    public function test_the_request_records_what_was_asked_and_what_it_replaces(): void
    {
        Event::fake([ApprovalRequested::class]);
        $request = $this->hold(ApproveLargeTable::class, 'update', 1, ['name' => 'Renamed', 'amount' => 900], reason: 'Price rise');

        $this->assertSame(ApprovalRequest::PENDING, $request->status);
        $this->assertSame('update', $request->action);
        $this->assertSame(1, $request->record_id);
        $this->assertSame('Small', $request->record_label);
        $this->assertSame(['name' => 'Renamed', 'amount' => 900], $request->payload);
        $this->assertSame(['name' => 'Small', 'amount' => 10], $request->original, 'what those fields held then');
        $this->assertSame('Price rise', $request->reason);
        $this->assertSame(AccUser::class.':'.$this->clerk->id, $request->requested_by);
        $this->assertSame('Clara Clerk', $request->requested_by_label);
        $this->assertNotNull($request->record_version);
        $this->assertSame('Small', GovOrder::find(1)->name, 'nothing was applied');
        Event::assertDispatched(ApprovalRequested::class);
    }

    public function test_a_create_is_labelled_from_its_values_and_has_no_record_yet(): void
    {
        $request = $this->request(action: 'create', id: null, changes: ['name' => 'Brand new', 'amount' => 900]);

        $this->assertNull($request->record_id);
        $this->assertSame('Brand new', $request->record_label);
        $this->assertNull($request->original);
    }

    public function test_how_people_are_told_apart_can_be_changed(): void
    {
        $this->service()->identifyUsing(fn ($user) => 'person-'.$user->name);

        $this->assertSame('person-Clara Clerk', $this->request()->requested_by);
        $this->service()->identifyUsing(fn ($user) => $user::class.':'.$user->getAuthIdentifier());
        $this->assertSame('guest', $this->service()->identity(null));
    }

    public function test_the_name_shown_for_a_person_can_be_changed(): void
    {
        $this->service()->labelUsing(fn ($user) => strtoupper($user->name));

        $this->assertSame('CLARA CLERK', $this->request()->requested_by_label);
        $this->service()->labelUsing(fn ($user) => null);
        $this->assertNull($this->service()->labelFor($this->clerk));
    }

    // ---- deciding -------------------------------------------------------------------------------------------------

    public function test_only_an_approver_who_did_not_ask_may_approve(): void
    {
        $request = $this->request();

        $this->assertStringContainsString('Sign in', (string) $this->service()->whyNotApprove(null, $request));
        $this->assertStringContainsString('not an approver', (string) $this->service()->whyNotApprove($this->clerk, $request), 'a clerk holds no approve permission');
        $this->assertNull($this->service()->whyNotApprove($this->manager, $request));

        $own = $this->hold(ApproveLargeTable::class, 'update', 2, ['name' => 'Mine', 'amount' => 700], as: $this->manager);
        $this->assertStringContainsString('someone else has to approve', (string) $this->service()->whyNotApprove($this->manager, $own));
        $this->assertNull($this->service()->whyNotApprove($this->other, $own));
    }

    public function test_a_table_can_let_people_approve_their_own_requests(): void
    {
        $own = $this->hold(ApproveSelfTable::class, 'update', 1, ['name' => 'Mine', 'amount' => 700], as: $this->manager);

        $this->assertNull($this->service()->whyNotApprove($this->manager, $own));
    }

    public function test_approving_applies_the_change_and_records_who_and_when(): void
    {
        Event::fake([ApprovalApproved::class]);
        $request = $this->request();

        $done = $this->service()->approve($request, $this->manager, 'Looks right');

        $this->assertSame(ApprovalRequest::APPROVED, $done->status);
        $this->assertSame('Max Manager', $done->decided_by_label);
        $this->assertSame(AccUser::class.':'.$this->manager->id, $done->decided_by);
        $this->assertNotNull($done->decided_at);
        $this->assertSame('Looks right', $done->decision_note);
        $this->assertSame('Renamed', GovOrder::find(1)->name);
        $this->assertSame(900, GovOrder::find(1)->amount);
        Event::assertDispatched(ApprovalApproved::class);
    }

    public function test_approving_a_create_makes_the_record_and_remembers_its_id(): void
    {
        $request = $this->request(action: 'create', id: null, changes: ['name' => 'Fresh', 'amount' => 900]);
        $this->assertSame(2, GovOrder::count());

        $done = $this->service()->approve($request, $this->manager);

        $this->assertSame(3, GovOrder::count());
        $this->assertSame('Fresh', GovOrder::find($done->record_id)->name);
    }

    public function test_approving_a_delete_an_archive_and_a_restore(): void
    {
        $this->service()->approve($this->request(ApproveAllTable::class, 'archive', 1, []), $this->manager);
        $this->assertNull(GovOrder::find(1));
        $this->assertNotNull(GovOrder::withTrashed()->find(1), 'archived, not gone');

        $this->service()->approve($this->request(ApproveAllTable::class, 'restore', 1, []), $this->manager);
        $this->assertNotNull(GovOrder::find(1));

        $this->service()->approve($this->request(ApproveAllTable::class, 'delete', 2, []), $this->manager);
        $this->assertNull(GovOrder::withTrashed()->find(2), 'deleted for good');
    }

    public function test_the_change_is_not_applied_if_the_record_moved_on(): void
    {
        $request = $this->request();
        Model::withoutTimestamps(fn () => null);
        $record = GovOrder::find(1);
        $record->updated_at = now()->addMinute();
        $record->saveQuietly();

        try {
            $this->service()->approve($request, $this->manager);
            $this->fail('refused');
        } catch (ApprovalException $e) {
            $this->assertStringContainsString('has changed since', $e->getMessage());
        }

        $this->assertSame(ApprovalRequest::PENDING, $request->fresh()->status, 'still waiting; it can be rejected');
        $this->assertSame('Small', GovOrder::find(1)->name);
    }

    public function test_an_archived_record_is_found_for_a_restore_request(): void
    {
        GovOrder::find(1)->delete();

        $this->assertNotNull(RowPolicy::find(GovOrder::class, 1), 'row policy lookups include archived records');
        $this->assertNotNull($this->hold(ApproveAllTable::class, 'restore', 1));
    }

    public function test_a_request_for_a_record_that_was_deleted_cannot_be_approved(): void
    {
        $request = $this->request();
        GovOrder::find(1)->forceDelete();

        $this->assertStringContainsString('no longer exists', (string) $this->service()->whyNotApprove($this->manager, $request));
    }

    public function test_a_request_decided_once_cannot_be_decided_again(): void
    {
        $request = $this->request();
        $this->service()->approve($request, $this->manager);

        $this->expectException(ApprovalException::class);
        $this->service()->approve($request->fresh(), $this->other);
    }

    public function test_if_applying_fails_the_request_stays_pending(): void
    {
        $request = $this->request(action: 'create', id: null, changes: ['amount' => 900]);

        try {
            $this->service()->approve($request, $this->manager);
            $this->fail('a record with no name cannot be stored');
        } catch (\Throwable $e) {
            $this->assertNotInstanceOf(ApprovalException::class, $e);
        }

        $this->assertSame(ApprovalRequest::PENDING, $request->fresh()->status);
        $this->assertNull($request->fresh()->decided_by);
    }

    public function test_a_rejection_applies_nothing_and_says_why(): void
    {
        Event::fake([ApprovalRejected::class]);
        $request = $this->request();

        $done = $this->service()->reject($request, $this->manager, 'Too much');

        $this->assertSame(ApprovalRequest::REJECTED, $done->status);
        $this->assertSame('Too much', $done->decision_note);
        $this->assertSame('Small', GovOrder::find(1)->name);
        Event::assertDispatched(ApprovalRejected::class);
    }

    public function test_a_rejection_needs_a_reason_unless_the_table_says_otherwise(): void
    {
        try {
            $this->service()->reject($this->request(), $this->manager, '  ');
            $this->fail('refused');
        } catch (ApprovalException $e) {
            $this->assertStringContainsString('Say why', $e->getMessage());
        }

        $free = $this->hold(ApproveSelfTable::class, 'update', 2, ['name' => 'x', 'amount' => 1], as: $this->clerk);
        $this->assertSame(ApprovalRequest::REJECTED, $this->service()->reject($free, $this->manager)->status);
    }

    public function test_only_an_approver_can_reject(): void
    {
        $this->expectException(ApprovalException::class);
        $this->service()->reject($this->request(), $this->clerk, 'no');
    }

    public function test_only_the_person_who_asked_can_cancel(): void
    {
        Event::fake([ApprovalCancelled::class]);
        $request = $this->request();

        try {
            $this->service()->cancel($request, $this->manager);
            $this->fail('refused');
        } catch (ApprovalException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(ApprovalRequest::CANCELLED, $this->service()->cancel($request, $this->clerk)->status);
        Event::assertDispatched(ApprovalCancelled::class);

        $this->expectException(ApprovalException::class);
        $this->service()->cancel($request->fresh(), $this->clerk);
    }

    public function test_approving_is_a_governed_action(): void
    {
        $request = $this->request();
        app(GovernanceRegistry::class)->define(GovernancePolicy::make('no-approvals')->appliesTo('*.approve')->rule(fn () => false)->message('Approvals are paused.'));

        $this->assertSame('Approvals are paused.', $this->service()->whyNotApprove($this->manager, $request));
        $this->expectExceptionMessage('Approvals are paused.');
        $this->service()->approve($request, $this->manager);
    }

    public function test_a_policy_with_an_approve_method_is_asked_about_the_record(): void
    {
        $request = $this->hold(ApprovePolicyTable::class, 'update', 2, ['name' => 'x', 'amount' => 1]);

        $this->assertSame('Not this one.', $this->service()->whyNotApprove($this->manager, $request), 'the policy refuses it for record 2');

        $allowed = $this->hold(ApprovePolicyTable::class, 'update', 1, ['name' => 'x', 'amount' => 1]);
        $this->assertNull($this->service()->whyNotApprove($this->manager, $allowed));
    }

    public function test_a_table_that_stopped_asking_for_approval_leaves_requests_to_be_cancelled(): void
    {
        $request = $this->request();
        $request->update(['definition_class' => GovOrderTable::class]);

        $this->assertStringContainsString('no longer asks for approval', (string) $this->service()->whyNotApprove($this->manager, $request));
        $request->update(['definition_class' => 'Gone\\Away\\Table']);
        $this->assertStringContainsString('no longer asks for approval', (string) $this->service()->whyNotApprove($this->manager, $request));
    }

    // ---- looking --------------------------------------------------------------------------------------------------

    public function test_pending_recent_and_by_record_lookups(): void
    {
        $one = $this->request(id: 1);
        $two = $this->request(id: 2);
        $this->request(GovOrderTable::class === 'x' ? ApproveAllTable::class : ApproveAllTable::class, 'update', 1, ['name' => 'other table', 'amount' => 1]);
        $this->service()->reject($two, $this->manager, 'no');

        $this->assertSame([$one->id], $this->service()->pending(ApproveLargeTable::class)->pluck('id')->all());
        $this->assertSame([$two->id], $this->service()->recent(ApproveLargeTable::class)->pluck('id')->all());
        $this->assertSame([1], array_keys($this->service()->pendingForRecords(ApproveLargeTable::class, [1, 2, 3])));
        $this->assertSame([], $this->service()->pendingForRecords(ApproveLargeTable::class, []));
        $this->assertNull($this->service()->pendingFor(ApproveLargeTable::class, 2), 'decided, so no longer pending');
    }

    // ---- the builder ----------------------------------------------------------------------------------------------

    public function test_the_builder_validates_what_it_is_given(): void
    {
        foreach ([
            fn () => GovOrderTable::builder()->requiresApproval(true),
            fn () => GovOrderTable::builder()->requiresApproval(true, 'p', ['publish']),
            fn () => GovOrderTable::builder()->requiresApproval(true, 'p', []),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('refused');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $def = GovOrderTable::builder()->requiresApproval(true, 'orders.approve', ['delete', 'delete'])->build();
        $this->assertSame(['delete'], $def->approval->kinds);
        $this->assertFalse($def->approval->selfApproval);
        $this->assertTrue($def->approval->rejectionNeedsReason);
        $this->assertNull(GovOrderTable::definition()->approval);
    }

    // ---- on a table -----------------------------------------------------------------------------------------------

    private function panel(string $table, ?int $edit = null)
    {
        $panel = Livewire::test(FormPanel::class, ['definitionClass' => $table]);

        return $edit === null ? $panel->call('openCreate', $table) : $panel->call('openEdit', $table, $edit);
    }

    public function test_a_form_that_needs_approval_sends_a_request_instead_of_saving(): void
    {
        $this->actingAs($this->clerk);

        $this->panel(ApproveLargeTable::class)->set('form.name', 'Big new order')->set('form.amount', 900)->call('submit')
            ->assertHasNoErrors()->assertSet('hasError', false)->assertDispatched('architect:approvals-changed')->assertDispatched('architect:toast:show');

        $this->assertSame(2, GovOrder::count(), 'nothing was created');
        $request = ApprovalRequest::first();
        $this->assertSame('create', $request->action);
        $this->assertSame('Big new order', $request->payload['name']);
    }

    public function test_a_form_that_does_not_need_approval_saves_as_ever(): void
    {
        $this->actingAs($this->clerk);

        $this->panel(ApproveLargeTable::class)->set('form.name', 'Small new order')->set('form.amount', 5)->call('submit')->assertDispatched('architect:created');

        $this->assertSame(3, GovOrder::count());
        $this->assertSame(0, ApprovalRequest::count());
    }

    public function test_an_edit_that_needs_approval_leaves_the_record_alone(): void
    {
        $this->actingAs($this->clerk);

        $this->panel(ApproveLargeTable::class, 1)->set('form.amount', 5000)->call('submit')->assertDispatched('architect:approvals-changed');

        $this->assertSame(10, GovOrder::find(1)->amount);
        $this->assertSame(5000, ApprovalRequest::first()->payload['amount']);
    }

    public function test_a_second_edit_of_a_waiting_record_says_why_it_cannot_go_through(): void
    {
        $this->actingAs($this->clerk);
        $this->panel(ApproveLargeTable::class, 1)->set('form.amount', 5000)->call('submit');

        $this->panel(ApproveLargeTable::class, 1)->set('form.amount', 6000)->call('submit')
            ->assertSet('hasError', true)
            ->assertSet('errorMessage', 'This record already has a change waiting for approval. It can be changed again once that is decided.');

        $this->assertSame(1, ApprovalRequest::count());
    }

    private function table(string $class = ApproveLargeTable::class)
    {
        return Livewire::test(Engine::class, ['definitionClass' => $class]);
    }

    public function test_delete_archive_and_restore_are_held_and_the_row_says_so(): void
    {
        $this->actingAs($this->clerk);
        $this->assertStringContainsString("architect:open-edit', { definitionClass", $this->table(ApproveAllTable::class)->html(), 'with nothing waiting the rows can be edited');

        $this->table(ApproveAllTable::class)->call('archive', 1)->assertSet('rowActionMessage', 'Sent for approval: it will take effect once someone approves it.');
        $this->assertNotNull(GovOrder::find(1), 'still there');

        $this->table(ApproveAllTable::class)->call('delete', 2);
        $this->assertNotNull(GovOrder::find(2));
        $this->assertSame(['archive', 'delete'], ApprovalRequest::orderBy('id')->pluck('action')->all());

        $html = $this->table(ApproveAllTable::class)->html();
        $this->assertSame(2, substr_count($html, 'data-approval-pending='));
        $this->assertStringContainsString('Pending approval', $html);
        $this->assertStringNotContainsString("architect:open-edit', { definitionClass", $html, 'no Edit while a change waits');
        $this->assertStringNotContainsString('wire:click="confirmDelete(', $html);
        $this->assertStringNotContainsString('wire:click="confirmArchive(', $html);
    }

    public function test_restoring_an_archived_record_is_held(): void
    {
        GovOrder::find(1)->delete();
        $this->actingAs($this->clerk);

        $this->table(ApproveAllTable::class)->call('restore', 1);

        $this->assertNull(GovOrder::find(1));
        $this->assertSame('restore', ApprovalRequest::first()->action);
    }

    public function test_a_second_request_for_the_same_record_is_refused_in_the_table(): void
    {
        $this->actingAs($this->clerk);
        $this->table(ApproveAllTable::class)->call('archive', 1);

        $this->table(ApproveAllTable::class)->call('delete', 1)->assertSet('rowActionError', 'This record already has a change waiting for approval. It can be changed again once that is decided.');
        $this->assertSame(1, ApprovalRequest::count());
    }

    public function test_inline_edits_are_held_too(): void
    {
        $this->actingAs($this->clerk);

        Livewire::test(Engine::class, ['definitionClass' => ApproveInlineTable::class])->call('saveRow', 1, ['name' => 'Inline', 'amount' => 900])->assertDispatched('row-edit:errors');

        $this->assertSame('Small', GovOrder::find(1)->name);
        $this->assertSame('Inline', ApprovalRequest::first()->payload['name']);
    }

    public function test_a_bulk_archive_holds_what_needs_approval_and_applies_the_rest(): void
    {
        $this->actingAs($this->clerk);

        $this->table(ApproveLargeTable::class)->set('selected', [1, 2])->call('bulkAction', 'archive')
            ->assertSet('bulkMessage', '1 sent for approval. Archived 1 record(s).');

        $this->assertNull(GovOrder::find(1), 'the small order was archived straight away');
        $this->assertNotNull(GovOrder::find(2), 'the large one waits');
        $this->assertSame(2, ApprovalRequest::first()->record_id);
    }

    public function test_a_clone_is_refused_when_creates_need_approval(): void
    {
        $this->actingAs($this->clerk);

        $this->table(ApproveCloneTable::class)->call('handleRowAction', 'clone', 1)->assertSet('rowActionError', 'This table holds new records for approval, so a record cannot be cloned. Create it from the form instead.');
        $this->assertSame(2, GovOrder::count());
    }

    public function test_an_import_cannot_sidestep_a_table_that_holds_new_records(): void
    {
        $definition = ApproveAllTable::builder()->importable(columns: ['name'], permission: 'orders.create')->requiresApproval(true, 'orders.approve')->build();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('holds new records for approval');

        app(ImportProcessor::class)->commit($definition, [['values' => ['name' => 'Imported'], 'errors' => [], 'duplicate' => false]], ['name' => Column::make('name')], 'o.csv', 1, false);
    }

    public function test_the_table_shows_its_queue_only_when_it_asks_for_approval(): void
    {
        $this->actingAs($this->clerk);

        $this->assertStringContainsString('data-arch-approvals', $this->table(ApproveLargeTable::class)->html());
        $this->assertStringNotContainsString('data-arch-approvals', $this->table(GovOrderTable::class)->html());
    }

    // ---- the queue ------------------------------------------------------------------------------------------------

    private function queue(?AccUser $as, string $table = ApproveLargeTable::class)
    {
        $this->actingAs($as ?? $this->clerk);

        return Livewire::test(ApprovalQueue::class, ['definitionClass' => $table]);
    }

    public function test_an_approver_sees_every_request_with_what_would_change(): void
    {
        $this->request();
        $this->hold(ApproveLargeTable::class, 'create', null, ['name' => 'Another', 'amount' => 900], as: $this->other);

        $this->queue($this->manager)
            ->assertSeeHtml('data-approval-kind="update"')
            ->assertSeeHtml('data-approval-kind="create"')
            ->assertSee('Small')->assertSee('Renamed')->assertSee('900')->assertSee('asked by Clara Clerk', false)
            ->assertSeeHtml('data-approval-action="approve"');
    }

    public function test_the_queue_lists_only_the_fields_that_differ(): void
    {
        $this->request(changes: ['name' => 'Small', 'amount' => 900]);

        $html = $this->queue($this->manager)->html();

        $this->assertStringContainsString('Amount', $html);
        $this->assertStringNotContainsString('<th scope="row">Name</th>', $html, 'the name did not change');
    }

    public function test_someone_else_sees_only_their_own_requests_and_can_cancel_them(): void
    {
        $this->request();
        $this->hold(ApproveLargeTable::class, 'create', null, ['name' => 'Not yours', 'amount' => 900], as: $this->other);

        $this->queue($this->clerk)
            ->assertSee('Small')->assertDontSee('Not yours')
            ->assertDontSeeHtml('data-approval-action="approve"')
            ->assertSeeHtml('data-approval-action="cancel"')
            ->call('cancel', ApprovalRequest::where('action', 'update')->value('id'))
            ->assertSet('message', 'Request cancelled.');

        $this->assertSame(ApprovalRequest::CANCELLED, ApprovalRequest::where('action', 'update')->value('status'));
    }

    public function test_approving_from_the_queue_applies_the_change_and_refreshes_the_table(): void
    {
        $request = $this->request();

        $this->queue($this->manager)->call('approve', $request->id)->assertSet('message', 'Approved, and applied.')->assertDispatched('architect:refresh');

        $this->assertSame('Renamed', GovOrder::find(1)->name);
        $this->assertSame(ApprovalRequest::APPROVED, $request->fresh()->status);
    }

    public function test_you_cannot_approve_your_own_request_from_the_queue(): void
    {
        $own = $this->hold(ApproveLargeTable::class, 'update', 2, ['name' => 'Mine', 'amount' => 700], as: $this->manager);

        $this->queue($this->manager)
            ->assertDontSeeHtml('data-approval-action="approve"')->assertSeeHtml('data-approval-why')
            ->call('approve', $own->id)->assertSet('error', 'You asked for this change, so someone else has to approve it.');

        $this->assertSame(500, GovOrder::find(2)->amount);
    }

    public function test_a_clerk_cannot_approve_by_calling_the_action(): void
    {
        $request = $this->request();

        $this->queue($this->clerk)->call('approve', $request->id)->assertSet('error', 'You are not an approver for this table.');

        $this->assertSame('Small', GovOrder::find(1)->name);
    }

    public function test_rejecting_from_the_queue_asks_for_a_reason(): void
    {
        $request = $this->request();

        $this->queue($this->manager)
            ->call('startReject', $request->id)->assertSeeHtml('data-approval-note')
            ->call('reject')->assertSet('error', 'Say why it is being rejected, so the person who asked knows.')
            ->set('note', 'Over budget')->call('reject')->assertSet('message', 'Rejected.');

        $this->assertSame('Over budget', $request->fresh()->decision_note);
    }

    public function test_a_request_for_another_table_cannot_be_reached_from_this_queue(): void
    {
        $elsewhere = $this->request(ApproveAllTable::class, 'update', 1, ['name' => 'x', 'amount' => 1]);

        $this->queue($this->manager)->call('approve', $elsewhere->id)->assertSet('error', 'That request no longer exists.');

        $this->assertSame(ApprovalRequest::PENDING, $elsewhere->fresh()->status);
    }

    public function test_recent_decisions_show_who_decided_and_why(): void
    {
        $this->service()->reject($this->request(), $this->manager, 'Over budget');

        $this->queue($this->manager)->assertSeeHtml('data-approval-status="rejected"')->assertSee('Over budget')->assertSee('Max Manager');
        $this->queue($this->other)->assertSeeHtml('data-approval-status="rejected"');
        $this->queue($this->user(['name' => 'Stranger', 'role' => 'clerk']))->assertDontSeeHtml('data-approval-status="rejected"');
    }

    public function test_the_queue_needs_permission_to_read_the_table(): void
    {
        $this->actingAs($this->user(['name' => 'No role', 'role' => 'nobody']));

        Livewire::test(ApprovalQueue::class, ['definitionClass' => ApproveLargeTable::class])->assertForbidden();
    }

    // ---- notifications --------------------------------------------------------------------------------------------

    public function test_approval_events_are_notification_triggers(): void
    {
        $triggers = app(TriggerRegistry::class);

        foreach (['approval.requested', 'approval.approved', 'approval.rejected', 'approval.cancelled', 'governance.blocked', 'consent.granted', 'consent.withdrawn'] as $key) {
            $this->assertTrue($triggers->has($key), $key);
        }
    }

    public function test_a_missing_notification_table_never_breaks_an_approval(): void
    {
        Schema::drop('architect_notification_rules');
        AccessNotifications::reset();

        $this->assertNotNull($this->request());
        AccessNotifications::reset();
    }

    public function test_the_facade_reaches_the_service(): void
    {
        $this->assertSame($this->service(), Architect::approvals());
    }
}

class ApproveLargeTable extends GovOrderTable
{
    public static ?\Closure $spy = null;

    public static function definition(): ArchitectTableDefinition
    {
        return static::builder()->requiresApproval(function (Model $order, ApprovalContext $context): bool {
            if (self::$spy !== null) {
                (self::$spy)($order, $context);
            }

            return (int) $order->amount > 100;
        }, 'orders.approve')->build();
    }
}

class ApproveAllTable extends GovOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return static::builder()->requiresApproval(true, 'orders.approve')->build();
    }
}

final class ApproveDeletesOnlyTable extends GovOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->requiresApproval(true, 'orders.approve', ['delete'])->build();
    }
}

final class ApproveThrowingTable extends GovOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->requiresApproval(fn () => throw new \RuntimeException('rule bug'), 'orders.approve')->build();
    }
}

final class ApproveSelfTable extends GovOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->requiresApproval(true, 'orders.approve', allowSelfApproval: true, rejectionNeedsReason: false)->build();
    }
}

final class ApproveCloneTable extends GovOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->clonable()->requiresApproval(true, 'orders.approve')->build();
    }
}

final class ApproveInlineTable extends GovOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->formMode(create: 'slide-over', modify: 'inline')->requiresApproval(true, 'orders.approve')->build();
    }
}

final class ApprovePolicyTable extends GovOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->policy(ApproveOrderPolicy::class)->requiresApproval(true, 'orders.approve')->build();
    }
}

final class ApproveOrderPolicy
{
    public function viewAny(?AccUser $user): bool
    {
        return true;
    }

    public function view(?AccUser $user, GovOrder $order): bool
    {
        return true;
    }

    public function create(?AccUser $user): bool
    {
        return true;
    }

    public function update(?AccUser $user, GovOrder $order): bool
    {
        return true;
    }

    public function delete(?AccUser $user, GovOrder $order): bool
    {
        return true;
    }

    public function approve(?AccUser $user, GovOrder $order): Response|bool
    {
        return $order->getKey() === 1 ? true : Response::deny('Not this one.');
    }
}
