<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Access;

use Entelechy\Architect\Access\Policies\PolicyAuthorizer;
use Entelechy\Architect\Access\Policies\TablePolicy;
use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Permissions\GatePermissionResolver;
use Entelechy\Architect\Table\AbstractEloquentDataModel;
use Entelechy\Architect\Table\Actions\RowAction;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Export\CsvStreamExporter;
use Entelechy\Architect\Table\Livewire\Engine;
use Entelechy\Architect\Table\PermissionMap;
use Entelechy\Architect\Table\Permissions\PermissionGate;
use Entelechy\Architect\Table\QueryContext;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tests\Fixtures\Access\AccUser;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Livewire\Livewire;
use LogicException;

class PoliciesTest extends AccessTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('pol_orders', function ($table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->string('status')->default('open');
            $table->timestamps();
        });

        foreach ([[1, 'Ann order', 1], [2, 'Bob order', 2], [3, 'Ann second', 1], [4, 'Nobody order', null]] as [$id, $name, $owner]) {
            PolOrder::create(['id' => $id, 'name' => $name, 'owner_id' => $owner]);
        }

        // ids 1 (Ann), 2 (Bob), 3 (an admin), 4 (root)
        foreach ([['Ann', 'member'], ['Bob', 'member'], ['Adm', 'admin'], ['Root', 'root']] as [$name, $role]) {
            AccUser::create(['name' => $name, 'role' => $role]);
        }
    }

    private function as(string $name): AccUser
    {
        $user = AccUser::where('name', $name)->firstOrFail();
        $this->actingAs($user);

        return $user;
    }

    private function authorizer(?string $policy = PolOrderPolicy::class): PolicyAuthorizer
    {
        return new PolicyAuthorizer(new TablePolicy($policy), PolOrder::class);
    }

    private function order(int $id): PolOrder
    {
        return PolOrder::findOrFail($id);
    }

    // ── The builder ─────────────────────────────────────────────────────────

    public function test_the_proposed_api_builds_without_permission_nodes(): void
    {
        $def = PolicyOnlyTable::definition();

        $this->assertSame(PolOrderPolicy::class, $def->policy?->class);
        $this->assertEquals(PermissionMap::none(), $def->permissions);
        $this->assertSame('', $def->permissions->read);
    }

    public function test_a_table_needs_nodes_or_a_policy(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('permissions() or policy() is required');

        TableBuilder::make()->title('x')->model(PolOrderModel::class)->column(Column::make('name')->type('text'))->build();
    }

    public function test_a_missing_policy_class_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        TableBuilder::make()->policy('No\\Such\\Policy');
    }

    public function test_policy_and_nodes_can_be_given_together(): void
    {
        $def = TableBuilder::make()->title('x')->model(PolOrderModel::class)->permissions(read: 'o.read', create: 'o.create', modify: 'o.modify', remove: 'o.remove')->policy(PolOrderPolicy::class)->column(Column::make('name')->type('text'))->build();

        $this->assertSame('o.read', $def->permissions->read);
        $this->assertSame(PolOrderPolicy::class, $def->policy?->class);
    }

    // ── The authorizer ──────────────────────────────────────────────────────

    public function test_each_table_ability_calls_the_matching_policy_method(): void
    {
        $authorizer = $this->authorizer();
        $ann = $this->as('Ann');
        $bob = AccUser::where('name', 'Bob')->first();

        $this->assertTrue($authorizer->allows($ann, 'viewAny'));
        $this->assertTrue($authorizer->allows($ann, 'view', $this->order(1)));
        $this->assertFalse($authorizer->allows($ann, 'view', $this->order(2)), 'view: only the owner or an admin');
        $this->assertTrue($authorizer->allows($ann, 'update', $this->order(1)));
        $this->assertFalse($authorizer->allows($bob, 'update', $this->order(1)));
        $this->assertFalse($authorizer->allows($ann, 'create'), 'create: admins only');
        $this->assertFalse($authorizer->allows($ann, 'delete', $this->order(1)));
    }

    public function test_the_policys_own_before_and_the_applications_gate_hooks_apply(): void
    {
        $authorizer = $this->authorizer();
        $admin = AccUser::where('name', 'Adm')->first();
        $root = AccUser::where('name', 'Root')->first();

        $this->assertTrue($authorizer->allows($admin, 'create'));
        $this->assertTrue($authorizer->allows($admin, 'delete', $this->order(2)));
        $this->assertTrue($authorizer->allows($root, 'update', $this->order(2)), "the policy's before() lets root do anything");

        Gate::before(fn ($user, $ability) => $user->name === 'Bob' ? true : null);
        $this->assertTrue($authorizer->allows(AccUser::where('name', 'Bob')->first(), 'delete', $this->order(1)), 'an app-wide Gate::before (a super-admin rule) is honoured');
    }

    public function test_a_response_message_is_kept(): void
    {
        $response = $this->authorizer()->inspect(AccUser::where('name', 'Ann')->first(), 'update', $this->order(2));

        $this->assertTrue($response->denied());
        $this->assertSame('Only the owner can edit this.', $response->message());
        $this->assertInstanceOf(Response::class, $response);
    }

    public function test_a_method_the_policy_lacks_is_a_refusal_with_fallbacks_for_view_and_restore(): void
    {
        $authorizer = new PolicyAuthorizer(new TablePolicy(ThinPolicy::class), PolOrder::class);
        $user = AccUser::where('name', 'Ann')->first();

        $this->assertTrue($authorizer->allows($user, 'viewAny'));
        $this->assertTrue($authorizer->allows($user, 'view', $this->order(2)), 'no view method: viewAny stands in');
        $this->assertTrue($authorizer->allows($user, 'restore', $this->order(2)), 'no restore method: update stands in');
        $this->assertFalse($authorizer->allows($user, 'delete', $this->order(1)), 'no delete method: refused');
        $this->assertFalse($authorizer->allows($user, 'create'));
        $this->assertFalse($authorizer->allows($user, 'approve', $this->order(1)));
        $this->assertTrue($authorizer->defines('viewAny'));
        $this->assertFalse($authorizer->defines('delete'));
    }

    public function test_guests_are_refused_by_a_policy_that_needs_a_user_and_allowed_by_one_that_does_not(): void
    {
        $this->assertFalse($this->authorizer()->allows(null, 'viewAny'));
        $this->assertTrue($this->authorizer(GuestPolicy::class)->allows(null, 'viewAny'));
    }

    public function test_the_policy_is_not_registered_globally(): void
    {
        $this->authorizer()->allows(AccUser::first(), 'viewAny');

        $this->assertNull(Gate::getPolicyFor(PolOrder::class), 'the table\'s policy was added to a copy of the Gate');
    }

    public function test_without_a_class_laravels_own_policy_is_used_and_a_missing_one_is_explained(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('No Laravel policy found for '.PolOrder::class);

        $this->authorizer(null)->ensureExists();
    }

    public function test_an_auto_discovered_policy_is_used(): void
    {
        Gate::policy(PolOrder::class, PolOrderPolicy::class);
        $authorizer = $this->authorizer(null);

        $authorizer->ensureExists();
        $this->assertTrue($authorizer->allows(AccUser::where('name', 'Ann')->first(), 'update', $this->order(1)));
        $this->assertFalse($authorizer->allows(AccUser::where('name', 'Bob')->first(), 'update', $this->order(1)));
    }

    // ── The table's gate ────────────────────────────────────────────────────

    public function test_read_and_create_ask_view_any_and_create(): void
    {
        $gate = app(PermissionGate::class);
        $def = PolicyOnlyTable::definition();

        $gate->assertCanRead($this->as('Ann'), $def);
        $this->assertFalse($gate->policyAllows($this->as('Ann'), $def, 'create'));
        $this->assertTrue($gate->policyAllows($this->as('Adm'), $def, 'create'));

        $this->expectException(AuthorizationException::class);
        $gate->assertCanCreate($this->as('Ann'), $def);
    }

    public function test_a_guest_cannot_open_a_policy_gated_table(): void
    {
        $this->expectException(AuthorizationException::class);

        app(PermissionGate::class)->assertCanRead(null, PolicyOnlyTable::definition());
    }

    public function test_record_actions_ask_view_update_and_delete_about_the_record(): void
    {
        $gate = app(PermissionGate::class);
        $def = PolicyOnlyTable::definition();
        $model = app(PolOrderModel::class);
        $ann = $this->as('Ann');

        $gate->assertCanActOnRecord($ann, $def, $model, 'read', 1);
        $gate->assertCanActOnRecord($ann, $def, $model, 'modify', 1);

        foreach ([['read', 2], ['modify', 2], ['remove', 1], ['remove', 3]] as [$action, $id]) {
            try {
                $gate->assertCanActOnRecord($ann, $def, $model, $action, $id);
                $this->fail("{$action} on {$id} should be refused");
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $gate->assertCanActOnRecord($this->as('Adm'), $def, $model, 'remove', 2);
    }

    public function test_a_restore_asks_the_policys_restore_ability_not_delete(): void
    {
        $gate = app(PermissionGate::class);
        $def = PolicyOnlyTable::definition();
        $model = app(PolOrderModel::class);
        $ann = $this->as('Ann');

        // The policy has no restore method, so update stands in: Ann may restore her own order but not delete it.
        $gate->assertCanActOnRecord($ann, $def, $model, 'remove', 1, 'restore');

        $this->expectException(AuthorizationException::class);
        $gate->assertCanActOnRecord($ann, $def, $model, 'remove', 2, 'restore');
    }

    public function test_a_refusal_carries_the_policys_message(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('Only the owner can edit this.');

        app(PermissionGate::class)->assertCanActOnRecord($this->as('Ann'), PolicyOnlyTable::definition(), app(PolOrderModel::class), 'modify', 2);
    }

    public function test_a_record_that_does_not_exist_is_refused_like_one_the_policy_refuses(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('Not authorised.');

        app(PermissionGate::class)->assertCanActOnRecord($this->as('Adm'), PolicyOnlyTable::definition(), app(PolOrderModel::class), 'modify', 999);
    }

    public function test_nodes_and_the_policy_must_both_allow(): void
    {
        $this->app->bind(PermissionResolver::class, fn () => new class implements PermissionResolver
        {
            public function can(?Authenticatable $user, string $node): bool
            {
                return $node !== 'o.modify';
            }

            public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
            {
                return true;
            }
        });
        $def = BothTable::definition();
        $gate = app(PermissionGate::class);
        $ann = $this->as('Ann');

        $gate->assertCanRead($ann, $def);

        try {
            $gate->assertCanActOnRecord($ann, $def, app(PolOrderModel::class), 'modify', 1);
            $this->fail('the node refuses, so the policy saying yes is not enough');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('o.modify', $e->getMessage());
        }

        // and the other way round: the node allows, the policy refuses
        $this->expectException(AuthorizationException::class);
        $gate->assertCanActOnRecord($ann, $def, app(PolOrderModel::class), 'read', 2);
    }

    public function test_buttons_follow_the_permission_nodes_as_well_as_the_policy(): void
    {
        $this->as('Adm');
        $html = $this->html(BothTable::class);
        $this->assertStringContainsString("open-create', { definitionClass", $html);
        $this->assertStringContainsString("architect:open-edit', { definitionClass", $html);

        $this->app->bind(PermissionResolver::class, fn () => new class implements PermissionResolver
        {
            public function can(?Authenticatable $user, string $node): bool
            {
                return ! in_array($node, ['o.create', 'o.modify'], true);
            }

            public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
            {
                return true;
            }
        });

        $html = $this->html(BothTable::class);
        $this->assertStringContainsString('Ann order', $html);
        $this->assertStringNotContainsString("open-create', { definitionClass", $html, 'the policy allows create, the node does not');
        $this->assertStringNotContainsString("architect:open-edit', { definitionClass", $html);
    }

    public function test_a_table_without_a_policy_is_unchanged(): void
    {
        $def = TableBuilder::make()->title('x')->model(PolOrderModel::class)->permissions(read: 'o.read', create: 'o.create', modify: 'o.modify', remove: 'o.remove')->column(Column::make('name')->type('text'))->build();
        $gate = app(PermissionGate::class);

        $this->assertNull($def->policy);
        $gate->assertCanActOnRecord($this->as('Ann'), $def, app(PolOrderModel::class), 'modify', 2);
        $this->assertTrue($gate->policyAllows($this->as('Ann'), $def, 'create'));
    }

    public function test_an_empty_node_is_satisfied(): void
    {
        $gate = app(PermissionGate::class);

        $this->assertTrue($gate->userCan($this->as('Ann'), ''));
    }

    // ── The rendered table ──────────────────────────────────────────────────

    private function html(string $definition = PolicyOnlyTable::class): string
    {
        return Livewire::test(Engine::class, ['definitionClass' => $definition])->html();
    }

    public function test_rows_the_user_may_not_view_are_left_out(): void
    {
        $this->as('Ann');
        $html = $this->html();

        $this->assertStringContainsString('Ann order', $html);
        $this->assertStringContainsString('Ann second', $html);
        $this->assertStringNotContainsString('Bob order', $html);
        $this->assertStringNotContainsString('Nobody order', $html);

        $this->as('Adm');
        $html = $this->html();

        foreach (['Ann order', 'Bob order', 'Nobody order'] as $name) {
            $this->assertStringContainsString($name, $html);
        }
    }

    public function test_buttons_for_things_the_policy_refuses_are_not_drawn(): void
    {
        $this->as('Ann');
        $html = $this->html();

        $this->assertStringContainsString('id: 1 })', $html, 'Ann can edit her own order');
        $this->assertStringContainsString('id: 3 })', $html);
        $this->assertStringNotContainsString('confirmDelete(1,', $html, 'but not delete it: that is for admins');

        $this->as('Adm');
        $html = $this->html();
        $this->assertStringContainsString('confirmDelete(1,', $html);
        $this->assertStringContainsString('confirmDelete(2,', $html);
    }

    public function test_the_new_button_follows_the_create_ability(): void
    {
        $this->as('Ann');
        $this->assertStringNotContainsString("open-create', { definitionClass", $this->html());

        $this->as('Adm');
        $this->assertStringContainsString("open-create', { definitionClass", $this->html());
    }

    public function test_a_user_the_policy_turns_away_cannot_open_the_table(): void
    {
        $this->actingAs($this->user(['name' => 'Blocked', 'role' => 'blocked']));

        Livewire::test(Engine::class, ['definitionClass' => PolicyOnlyTable::class])->assertForbidden();
    }

    public function test_row_actions_can_name_a_policy_ability(): void
    {
        $this->as('Ann');
        $this->assertStringNotContainsString('/approve/1', $this->html(AbilityActionTable::class), 'approve is for admins');

        $this->as('Adm');
        $this->assertStringContainsString('/approve/1', $this->html(AbilityActionTable::class));
    }

    public function test_a_row_action_ability_is_enforced_when_it_runs(): void
    {
        $this->as('Ann');
        $component = Livewire::test(Engine::class, ['definitionClass' => AbilityActionTable::class]);

        $component->call('handleRowAction', 'approve', 1)->assertForbidden();

        $this->as('Adm');
        $component = Livewire::test(Engine::class, ['definitionClass' => AbilityActionTable::class]);
        $component->call('handleRowAction', 'approve', 1)->assertOk();
    }

    public function test_a_row_action_ability_must_be_a_method_name(): void
    {
        $this->expectException(InvalidArgumentException::class);

        RowAction::make('x')->ability('approve; drop');
    }

    public function test_the_csv_export_leaves_out_rows_the_user_may_not_view(): void
    {
        $user = $this->as('Ann');
        $def = PolicyOnlyTable::definition();
        $context = new QueryContext(search: '', filters: [], sortColumn: null, sortDirection: 'asc', page: 1, perPage: 500);

        ob_start();
        app(CsvStreamExporter::class)->stream($def, $context, null, $user)->sendContent();
        $csv = (string) ob_get_clean();

        $this->assertStringContainsString('Ann order', $csv);
        $this->assertStringContainsString('Ann second', $csv);
        $this->assertStringNotContainsString('Bob order', $csv);
        $this->assertStringNotContainsString('Nobody order', $csv);
    }

    public function test_per_record_scope_for_a_data_model_can_ask_the_gate_resolver(): void
    {
        config(['architect.permissions.resolver' => GatePermissionResolver::class]);
        $this->app->forgetInstance(PermissionResolver::class);
        Gate::policy(PolOrder::class, PolOrderPolicy::class);
        $resolver = app(PermissionResolver::class);
        $ann = $this->as('Ann');

        $this->assertInstanceOf(GatePermissionResolver::class, $resolver);
        $this->assertTrue($resolver->canOnRecord($ann, 'update', $this->order(1)));
        $this->assertFalse($resolver->canOnRecord($ann, 'update', $this->order(2)));
        $this->assertTrue($resolver->canOnRecord($ann, 'act', $this->order(2)), 'Architect\'s own "act" has no policy method, so it is not refused');
    }

    // ── The Gate resolver ───────────────────────────────────────────────────

    public function test_the_gate_resolver_answers_nodes_from_the_gate(): void
    {
        Gate::define('members.view', fn ($user) => $user->name === 'Ann');
        $resolver = new GatePermissionResolver;

        $this->assertTrue($resolver->can(AccUser::where('name', 'Ann')->first(), 'members.view'));
        $this->assertFalse($resolver->can(AccUser::where('name', 'Bob')->first(), 'members.view'));
        $this->assertFalse($resolver->can(AccUser::where('name', 'Ann')->first(), 'undefined.ability'));
        $this->assertFalse($resolver->can(null, 'members.view'));
    }

    public function test_the_gate_resolver_honours_gate_before_so_a_spatie_style_hook_works(): void
    {
        Gate::before(fn ($user, $ability) => $user?->name === 'Root' ? true : null);

        $this->assertTrue((new GatePermissionResolver)->can(AccUser::where('name', 'Root')->first(), 'anything.at.all'));
        $this->assertFalse((new GatePermissionResolver)->can(AccUser::where('name', 'Ann')->first(), 'anything.at.all'));
    }

    public function test_record_questions_with_no_rule_are_not_refused(): void
    {
        $resolver = new GatePermissionResolver;

        $this->assertTrue($resolver->canOnRecord(AccUser::first(), 'act', new \stdClass));
        $this->assertTrue($resolver->canOnRecord(AccUser::first(), 'act', $this->order(1)));
        Gate::define('archive', fn () => false);
        $this->assertFalse($resolver->canOnRecord(AccUser::first(), 'archive', $this->order(1)));
    }
}

final class PolOrder extends Model
{
    protected $table = 'pol_orders';

    protected $guarded = [];
}

final class PolOrderModel extends AbstractEloquentDataModel
{
    public function modelClass(): string
    {
        return PolOrder::class;
    }
}

final class PolOrderPolicy
{
    public function before(?AccUser $user): ?bool
    {
        return $user?->role === 'root' ? true : null;
    }

    public function viewAny(AccUser $user): bool
    {
        return $user->role !== 'blocked';
    }

    public function view(AccUser $user, PolOrder $order): bool
    {
        return $user->role === 'admin' || (int) $order->owner_id === (int) $user->getKey();
    }

    public function create(AccUser $user): bool
    {
        return $user->role === 'admin';
    }

    public function update(AccUser $user, PolOrder $order): Response|bool
    {
        return $user->role === 'admin' || (int) $order->owner_id === (int) $user->getKey() ? true : Response::deny('Only the owner can edit this.');
    }

    public function delete(AccUser $user, PolOrder $order): bool
    {
        return $user->role === 'admin';
    }

    public function approve(AccUser $user, PolOrder $order): bool
    {
        return $user->role === 'admin';
    }
}

final class ThinPolicy
{
    public function viewAny(AccUser $user): bool
    {
        return true;
    }

    public function update(AccUser $user, PolOrder $order): bool
    {
        return true;
    }
}

final class GuestPolicy
{
    public function viewAny(?AccUser $user): bool
    {
        return true;
    }
}

abstract class PolTableBase implements ProvidesTableDefinition
{
    protected static function base(): TableBuilder
    {
        return TableBuilder::make()
            ->title('Orders')
            ->model(PolOrderModel::class)
            ->creatable()
            ->deletable()
            ->column(Column::make('name')->label('Name')->type('text'))
            ->paginate(10);
    }
}

final class PolicyOnlyTable extends PolTableBase
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::base()->policy(PolOrderPolicy::class)->build();
    }
}

final class BothTable extends PolTableBase
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::base()->permissions(read: 'o.read', create: 'o.create', modify: 'o.modify', remove: 'o.remove')->policy(PolOrderPolicy::class)->build();
    }
}

final class GuestEditTable extends PolTableBase
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::base()->policy(GuestPolicy::class)->build();
    }
}

final class BlockedViewAnyTable extends PolTableBase
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::base()->policy(PolOrderPolicy::class)->build();
    }
}

final class AbilityActionTable extends PolTableBase
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::base()->policy(PolOrderPolicy::class)->rowAction(RowAction::make('approve')->label('Approve')->icon('fas fa-check')->ability('approve')->url('/approve/{id}')->newWindow())->build();
    }
}
