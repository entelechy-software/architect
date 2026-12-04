<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Access;

use Entelechy\Architect\Access\Roles\Role;
use Entelechy\Architect\Access\Roles\RoleAwarePermissionResolver;
use Entelechy\Architect\Access\Roles\RoleGate;
use Entelechy\Architect\Access\Roles\RolePermissionResolver;
use Entelechy\Architect\Access\Roles\RoleRegistry;
use Entelechy\Architect\Architect;
use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Permissions\AllowAllPermissionResolver;
use Entelechy\Architect\Support\Doctor\RoleAuditor;
use Entelechy\Architect\Tests\Fixtures\Access\AccHasRolesUser;
use Entelechy\Architect\Tests\Fixtures\Access\AccSpatieUser;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;

class RolesTest extends AccessTestCase
{
    private function billing(): array
    {
        return [
            'support-agent' => ['permissions' => ['tickets.*', 'members.view']],
            'billing-admin' => ['label' => 'Billing Admin', 'permissions' => ['invoices.*', '!invoices.delete'], 'inherits' => ['support-agent']],
            'root' => ['permissions' => ['*']],
        ];
    }

    // ── Patterns ────────────────────────────────────────────────────────────

    public function test_permission_patterns(): void
    {
        foreach ([
            ['invoices.view', 'invoices.view', true], ['invoices.*', 'invoices.view', true], ['invoices.*', 'invoices.view.own', true], ['invoices.*', 'invoices', false],
            ['*', 'anything.at.all', true], ['*.view', 'members.view', true], ['*.view', 'members.edit', false], ['a.*.c', 'a.b.c', true], ['a.*.c', 'a.b.d', false],
            ['invoices.view', 'invoices.viewer', false], ['invoices', 'invoices.view', false], ['a.b', 'axb', false], ['inv*', 'invoices.view', true],
        ] as [$pattern, $node, $expected]) {
            $this->assertSame($expected, Role::matches($pattern, $node), "{$pattern} vs {$node}");
        }
    }

    // ── Definitions ─────────────────────────────────────────────────────────

    public function test_the_proposed_shape_is_read(): void
    {
        $roles = $this->roles($this->billing());

        $this->assertSame(['support-agent', 'billing-admin', 'root'], array_keys($roles->all()));
        $this->assertSame('Billing Admin', $roles->get('billing-admin')?->label);
        $this->assertSame('support-agent', $roles->get('support-agent')?->label);
        $this->assertFalse($roles->isEmpty());
        $this->assertTrue($this->roles([])->isEmpty());
    }

    public function test_inheritance_folds_the_parent_in(): void
    {
        $roles = $this->roles($this->billing());

        $this->assertEqualsCanonicalizing(['invoices.*', 'tickets.*', 'members.view'], $roles->permissions('billing-admin')['allow']);
        $this->assertSame(['invoices.delete'], $roles->permissions('billing-admin')['deny']);
        $this->assertSame(['tickets.*', 'members.view'], $roles->permissions('support-agent')['allow']);
    }

    public function test_inheritance_is_multi_level_and_loops_do_not_hang(): void
    {
        $roles = $this->roles([
            'a' => ['permissions' => ['a.x'], 'inherits' => ['b']],
            'b' => ['permissions' => ['b.x'], 'inherits' => ['c']],
            'c' => ['permissions' => ['c.x']],
            'loop1' => ['permissions' => ['l1'], 'inherits' => ['loop2']],
            'loop2' => ['permissions' => ['l2'], 'inherits' => ['loop1']],
            'self' => ['permissions' => ['s'], 'inherits' => ['self']],
            'orphan' => ['permissions' => ['o'], 'inherits' => ['missing']],
        ]);

        $this->assertEqualsCanonicalizing(['a.x', 'b.x', 'c.x'], $roles->permissions('a')['allow']);
        $this->assertEqualsCanonicalizing(['l1', 'l2'], $roles->permissions('loop1')['allow']);
        $this->assertSame(['s'], $roles->permissions('self')['allow']);
        $this->assertSame(['o'], $roles->permissions('orphan')['allow']);
        $this->assertSame(['allow' => [], 'deny' => []], $roles->permissions('nope'));
    }

    public function test_a_denial_beats_any_grant_from_any_role(): void
    {
        $roles = $this->roles($this->billing() + ['auditor' => ['permissions' => ['invoices.delete']]]);

        $this->assertTrue($roles->decide(['billing-admin'], 'invoices.view'));
        $this->assertFalse($roles->decide(['billing-admin'], 'invoices.delete'));
        $this->assertFalse($roles->decide(['billing-admin', 'auditor'], 'invoices.delete'), 'another role granting it does not undo a denial');
        $this->assertTrue($roles->decide(['auditor'], 'invoices.delete'));
        $this->assertNull($roles->decide(['billing-admin'], 'payroll.view'), 'not mentioned');
        $this->assertTrue($roles->decide(['root'], 'payroll.view'));
        $this->assertFalse($roles->decide(['root', 'billing-admin'], 'invoices.delete'), 'a denial beats the * grant too');
    }

    public function test_several_roles_add_up(): void
    {
        $roles = $this->roles($this->billing());

        $this->assertTrue($roles->decide(['support-agent', 'billing-admin'], 'tickets.close'));
        $this->assertNull($roles->decide(['support-agent'], 'invoices.view'));
        $this->assertNull($roles->decide([], 'invoices.view'));
        $this->assertNull($roles->decide(['unknown-role'], 'invoices.view'));
    }

    public function test_bad_definitions_are_dropped_not_fatal(): void
    {
        $roles = $this->roles(['Bad;Name' => ['permissions' => ['a']], 'ok' => ['permissions' => ['fine', 'bad node!', 5, '', '!', 'x y'], 'inherits' => ['ok2', 'bad name!']], 'str' => 'nope', 'a' => ['permissions' => 'not-a-list']]);

        $this->assertSame(['ok', 'str', 'a'], array_keys($roles->all()));
        $this->assertSame(['fine'], $roles->get('ok')?->allow);
        $this->assertSame(['ok2'], $roles->get('ok')?->inherits);
        $this->assertNotSame([], $roles->get('ok')?->problems);
        $this->assertSame([], $roles->get('str')?->allow);
    }

    public function test_role_names_may_be_ordinary_words_and_nothing_dangerous(): void
    {
        foreach (['Super Admin', 'billing-admin', 'team:owner', 'a.b', '9lives', 'x'] as $name) {
            $this->assertTrue(Role::validName($name), $name);
        }

        foreach (['', ' lead', '-x', "a\nb", 'a;b', 'a"b', "x\n", str_repeat('a', 61), 5, null] as $name) {
            $this->assertFalse(Role::validName($name), var_export($name, true));
        }
    }

    public function test_definitions_can_come_from_code_and_win_over_config(): void
    {
        $roles = $this->roles(['editor' => ['permissions' => ['posts.view']], 'viewer' => ['permissions' => ['posts.view']]]);
        Architect::defineRolesUsing(fn () => ['editor' => ['permissions' => ['posts.*']], 'from-db' => ['permissions' => ['x.y']]]);

        $this->assertSame(['posts.*'], $roles->get('editor')?->allow);
        $this->assertSame(['posts.view'], $roles->get('viewer')?->allow);
        $this->assertTrue($roles->has('from-db'));
    }

    // ── Who holds a role ────────────────────────────────────────────────────

    public function test_roles_are_read_from_the_roles_attribute_then_the_role_attribute(): void
    {
        $roles = $this->roles($this->billing());

        $this->assertSame(['support-agent', 'billing-admin'], $roles->rolesFor($this->user(['roles' => ['support-agent', 'billing-admin']])));
        $this->assertSame(['billing-admin'], $roles->rolesFor($this->user(['role' => 'billing-admin'])));
        $this->assertSame([], $roles->rolesFor($this->user()));
        $this->assertSame([], $roles->rolesFor(null));
    }

    public function test_the_user_model_can_say_so_itself(): void
    {
        $roles = $this->roles(['from-interface' => ['permissions' => ['a.b']]]);
        $user = AccHasRolesUser::create(['name' => 'h', 'role' => 'ignored']);

        $this->assertSame(['from-interface'], $roles->rolesFor($user));
        $this->assertTrue($roles->can($user, 'a.b'));
    }

    public function test_a_spatie_style_user_works_without_any_setup(): void
    {
        $roles = $this->roles(['from-spatie' => ['permissions' => ['a.b']]]);
        $user = AccSpatieUser::create(['name' => 's']);

        $this->assertSame(['from-spatie'], $roles->rolesFor($user));
        $this->assertTrue($roles->can($user, 'a.b'));
    }

    public function test_a_callback_beats_every_other_source_and_sees_guests(): void
    {
        $roles = $this->roles($this->billing());
        $roles->resolveUsing(fn ($user) => $user === null ? 'support-agent' : collect(['root']));

        $this->assertSame(['support-agent'], $roles->rolesFor(null));
        $this->assertSame(['root'], $roles->rolesFor($this->user(['role' => 'support-agent'])));
        $this->assertTrue($roles->can(null, 'tickets.close'));
    }

    public function test_role_models_in_a_relation_are_read_by_name(): void
    {
        $roles = $this->roles($this->billing());
        $roles->resolveUsing(fn () => collect([(object) ['name' => 'support-agent'], (object) ['name' => 'root'], (object) ['id' => 5]]));

        $this->assertSame(['support-agent', 'root'], $roles->rolesFor($this->user()));
    }

    public function test_odd_values_are_ignored(): void
    {
        $roles = $this->roles($this->billing());
        $roles->resolveUsing(fn () => ['root', 5, null, ['x'], 'bad name;', '', 'support-agent', 'root']);

        $this->assertSame(['root', 'support-agent'], $roles->rolesFor($this->user()));
    }

    public function test_has_role_and_can(): void
    {
        $roles = $this->roles($this->billing());
        $user = $this->user(['roles' => ['billing-admin']]);

        $this->assertTrue($roles->hasRole($user, 'billing-admin'));
        $this->assertTrue($roles->hasRole($user, 'nope', 'billing-admin'));
        $this->assertFalse($roles->hasRole($user, 'root'));
        $this->assertTrue($roles->can($user, 'tickets.close'));
        $this->assertFalse($roles->can($user, 'invoices.delete'));
        $this->assertFalse($roles->can($user, 'payroll.view'));
        $this->assertFalse($roles->can(null, 'tickets.close'));
    }

    public function test_an_undefined_role_name_is_kept_but_grants_nothing(): void
    {
        $roles = $this->roles($this->billing());
        $user = $this->user(['roles' => ['ghost']]);

        $this->assertSame(['ghost'], $roles->rolesFor($user));
        $this->assertFalse($roles->can($user, 'anything'));
    }

    public function test_the_current_users_roles_and_architect_can(): void
    {
        $this->roles($this->billing());
        config(['architect.permissions.resolver' => RolePermissionResolver::class]);
        $this->app->forgetInstance(PermissionResolver::class);

        $this->actingAs($this->user(['roles' => ['support-agent']]));

        $this->assertSame(['support-agent'], Architect::roles()->current());
        $this->assertTrue(Architect::can('tickets.close'));
        $this->assertFalse(Architect::can('invoices.view'));
    }

    // ── The resolver ────────────────────────────────────────────────────────

    public function test_the_role_resolver_is_closed_world_once_roles_exist(): void
    {
        $this->roles($this->billing());
        $resolver = app(RolePermissionResolver::class);

        $this->assertTrue($resolver->can($this->user(['roles' => ['billing-admin']]), 'invoices.view'));
        $this->assertFalse($resolver->can($this->user(['roles' => ['billing-admin']]), 'payroll.view'));
        $this->assertFalse($resolver->can($this->user(), 'invoices.view'), 'a user with no role has nothing');
        $this->assertFalse($resolver->can(null, 'invoices.view'));
    }

    public function test_with_no_roles_it_defers_to_the_inner_resolver_so_nobody_is_locked_out(): void
    {
        $this->roles([]);
        $resolver = app(RolePermissionResolver::class);

        $this->assertTrue($resolver->can($this->user(), 'anything'));

        config(['architect.permissions.inner' => DenyAll::class]);
        $this->assertFalse((new RolePermissionResolver(app(RoleRegistry::class)))->can($this->user(), 'anything'));
    }

    public function test_record_questions_always_go_to_the_inner_resolver(): void
    {
        $this->roles($this->billing());
        config(['architect.permissions.inner' => DenyAll::class]);
        $resolver = new RolePermissionResolver(app(RoleRegistry::class));

        $this->assertTrue($resolver->can($this->user(['roles' => ['root']]), 'anything'));
        $this->assertFalse($resolver->canOnRecord($this->user(['roles' => ['root']]), 'act', new \stdClass));
    }

    public function test_an_inner_resolver_that_is_itself_cannot_loop(): void
    {
        $this->roles([]);
        config(['architect.permissions.inner' => RolePermissionResolver::class]);
        $resolver = new RolePermissionResolver(app(RoleRegistry::class));

        $this->assertTrue($resolver->can($this->user(), 'x'));
        config(['architect.permissions.inner' => \stdClass::class]);
        $this->assertTrue((new RolePermissionResolver(app(RoleRegistry::class)))->can($this->user(), 'x'));
    }

    public function test_the_configured_resolver_is_what_every_component_asks(): void
    {
        $this->roles($this->billing());
        config(['architect.permissions.resolver' => RolePermissionResolver::class]);
        $this->app->forgetInstance(PermissionResolver::class);
        $this->actingAs($this->user(['roles' => ['support-agent']]));

        $html = Blade::render('<x-architect::badge can="tickets.close">ok</x-architect::badge><x-architect::badge can="invoices.view">no</x-architect::badge>');

        $this->assertStringContainsString('ok', $html);
        $this->assertStringNotContainsString('>no<', str_replace([' ', "\n"], '', $html));
        $this->assertInstanceOf(RolePermissionResolver::class, app(PermissionResolver::class));
    }

    public function test_the_default_resolver_is_unchanged(): void
    {
        $this->assertInstanceOf(AllowAllPermissionResolver::class, app(PermissionResolver::class));
        $this->assertTrue(app(PermissionResolver::class)->can(null, 'x'));
    }

    // ── Laravel's Gate ──────────────────────────────────────────────────────

    public function test_the_gate_bridge_lets_laravel_see_roles_and_leaves_everything_else_alone(): void
    {
        $roles = $this->roles($this->billing());
        RoleGate::register(app(GateContract::class), $roles);
        Gate::define('reports.run', fn ($user) => $user->name === 'runner');

        $admin = $this->user(['roles' => ['billing-admin']]);
        $runner = $this->user(['name' => 'runner']);

        $this->assertTrue($admin->can('invoices.view'));
        $this->assertTrue($admin->can('tickets.close'));
        $this->assertFalse($admin->can('invoices.delete'), 'a role denial is a Gate denial');
        $this->assertFalse($admin->can('payroll.view'), 'no rule, no ability');
        $this->assertFalse($admin->can('reports.run'), 'a Gate::define the roles do not mention still decides');
        $this->assertTrue($runner->can('reports.run'));
        $this->assertFalse($runner->can('invoices.view'));
    }

    public function test_the_gate_bridge_does_nothing_for_guests_or_without_roles(): void
    {
        $roles = $this->roles([]);
        RoleGate::register(app(GateContract::class), $roles);
        Gate::define('a.b', fn ($user = null) => true);

        $this->assertTrue(Gate::forUser($this->user())->allows('a.b'));

        $roles = $this->roles($this->billing());
        $this->assertFalse(Gate::forUser(null)->allows('invoices.view'));
    }

    public function test_the_config_switch_registers_the_bridge_at_boot(): void
    {
        $source = (string) file_get_contents(__DIR__.'/../../src/ArchitectServiceProvider.php');
        $config = require __DIR__.'/../../config/architect.php';

        $this->assertStringContainsString("config('architect.roles.gate', false)", $source);
        $this->assertFalse($config['roles']['gate']);
        $this->assertSame([], $config['roles']['definitions']);
    }

    // ── Doctor ──────────────────────────────────────────────────────────────

    public function test_the_doctor_reports_what_is_wrong(): void
    {
        $this->roles(['Bad;Name' => ['permissions' => ['a']], 'a' => ['permissions' => ['x'], 'inherits' => ['b']], 'b' => ['permissions' => ['y'], 'inherits' => ['a']], 'orphan' => ['permissions' => ['o'], 'inherits' => ['missing']], 'empty' => [], 'junk' => ['permissions' => ['bad!']]]);
        $findings = implode("\n", (new RoleAuditor)->findings());

        $this->assertStringContainsString('Bad;Name is ignored', $findings);
        $this->assertStringContainsString("Role 'a' inherits from itself through a loop", $findings);
        $this->assertStringContainsString("Role 'orphan' inherits from 'missing'", $findings);
        $this->assertStringContainsString("Role 'empty' has no permissions", $findings);
        $this->assertStringContainsString('architect.roles.definitions.junk.permissions has an entry', $findings);
        $this->assertStringContainsString('so they do not control any permission node', $findings);
    }

    public function test_the_doctor_is_quiet_for_a_working_setup(): void
    {
        $this->roles($this->billing());
        config(['architect.permissions.resolver' => RolePermissionResolver::class]);

        $this->assertSame([], (new RoleAuditor)->findings());
        $this->roles([]);
        $this->assertSame([], (new RoleAuditor)->findings());
    }

    public function test_the_doctor_accepts_a_custom_role_aware_resolver(): void
    {
        $this->roles($this->billing());
        config(['architect.permissions.resolver' => RoleAwareTestResolver::class]);

        $this->assertSame([], (new RoleAuditor)->findings());
    }

    public function test_the_doctor_warns_about_a_resolver_that_names_itself_as_inner(): void
    {
        $this->roles($this->billing());
        config(['architect.permissions.resolver' => RolePermissionResolver::class, 'architect.permissions.inner' => RolePermissionResolver::class]);

        $this->assertStringContainsString('cannot be the role resolver itself', implode("\n", (new RoleAuditor)->findings()));
    }
}

final class DenyAll implements PermissionResolver
{
    public function can(?Authenticatable $user, string $node): bool
    {
        return false;
    }

    public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
    {
        return false;
    }
}

final class RoleAwareTestResolver implements PermissionResolver, RoleAwarePermissionResolver
{
    public function can(?Authenticatable $user, string $node): bool
    {
        return app(RoleRegistry::class)->can($user, $node);
    }

    public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
    {
        return true;
    }
}
