<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Access;

use Carbon\Carbon;
use Entelechy\Architect\Access\Consent\ConsentManager;
use Entelechy\Architect\Access\Governance\Events\GovernanceActionBlocked;
use Entelechy\Architect\Access\Governance\Events\GovernanceViolationReported;
use Entelechy\Architect\Access\Governance\GovernanceContext;
use Entelechy\Architect\Access\Governance\GovernanceException;
use Entelechy\Architect\Access\Governance\GovernancePolicy;
use Entelechy\Architect\Access\Governance\GovernanceRegistry;
use Entelechy\Architect\Access\Roles\RolePermissionResolver;
use Entelechy\Architect\Architect;
use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Support\Doctor\GovernanceAuditor;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Livewire\Engine;
use Entelechy\Architect\Table\Livewire\FormPanel;
use Entelechy\Architect\Table\Livewire\ImportWizard;
use Entelechy\Architect\Table\Permissions\PermissionGate;
use Entelechy\Architect\Tests\Fixtures\Access\AccUser;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrder;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrderInlineTable;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrderModel;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrderNamedTable;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrderTable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Livewire\Livewire;

final class GovernanceTest extends AccessTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        app('translator')->addLines([
            'architect.governance_not_allowed_day' => 'This is not allowed on :day.',
            'architect.governance_allowed_hours' => 'This is only allowed between :start and :end (:timezone).',
            'architect.governance_consent_required' => "This needs your consent to ':consent' first.",
            'architect.governance_policy_blocked' => "This is blocked by the policy ':policy'.",
        ], 'en', 'architect');

        Schema::create('gov_orders', function ($table): void {
            $table->id();
            $table->string('name');
            $table->integer('amount')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        GovOrder::create(['name' => 'First', 'amount' => 10]);
        GovOrder::create(['name' => 'Second', 'amount' => 20]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function registry(): GovernanceRegistry
    {
        $registry = app(GovernanceRegistry::class);
        $registry->refresh();

        return $registry;
    }

    private function context(string $action = 'orders.delete', ?AccUser $user = null, mixed $record = null): GovernanceContext
    {
        [$resource, $verb] = explode('.', $action, 2);

        return new GovernanceContext($user, $action, $resource, $verb, $record);
    }

    private function at(string $time, string $timezone = 'UTC'): void
    {
        Carbon::setTestNow(Carbon::parse($time, $timezone));
    }

    // ---- patterns -------------------------------------------------------------------------------------------------

    public function test_a_policy_applies_to_the_actions_its_patterns_match(): void
    {
        $policy = GovernancePolicy::make('p')->appliesTo(['*.delete', 'invoices.*'])->except('invoices.view');

        $this->assertTrue($policy->covers('orders.delete'));
        $this->assertTrue($policy->covers('invoices.update'));
        $this->assertFalse($policy->covers('orders.update'));
        $this->assertFalse($policy->covers('invoices.view'), 'an exception wins');
        $this->assertTrue(GovernancePolicy::make('all')->appliesTo('*')->covers('anything.at_all'));
    }

    public function test_a_bad_name_or_pattern_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        GovernancePolicy::make('bad/name');
    }

    public function test_a_bad_pattern_is_ignored_and_reported(): void
    {
        $policy = GovernancePolicy::fromConfig('p', ['applies_to' => ['ok.delete', 'bad pattern!', 7]]);

        $this->assertSame(['ok.delete'], $policy->patternsApplied());
        $this->assertCount(2, $policy->problems());
    }

    // ---- hours and days -------------------------------------------------------------------------------------------

    public function test_hours_allow_inside_the_window_and_block_outside_it(): void
    {
        $this->registry()->define(GovernancePolicy::make('hours')->appliesTo('*.delete')->hours('09:00', '18:00'));

        $this->at('2026-03-02 09:00:00');
        $this->assertTrue($this->registry()->decide($this->context())->allowed, 'the start is inclusive');

        $this->at('2026-03-02 17:59:00');
        $this->assertTrue($this->registry()->decide($this->context())->allowed);

        $this->at('2026-03-02 18:00:00');
        $decision = $this->registry()->decide($this->context());
        $this->assertFalse($decision->allowed, 'the end is exclusive');
        $this->assertSame('hours', $decision->policy);
        $this->assertStringContainsString('between 09:00 and 18:00', (string) $decision->message);

        $this->at('2026-03-02 08:59:00');
        $this->assertFalse($this->registry()->decide($this->context())->allowed);
    }

    public function test_a_window_that_ends_before_it_starts_runs_overnight(): void
    {
        $this->registry()->define(GovernancePolicy::make('night')->appliesTo('*.delete')->hours('22:00', '06:00'));

        foreach (['23:30', '00:15', '05:59'] as $time) {
            $this->at("2026-03-02 {$time}:00");
            $this->assertTrue($this->registry()->decide($this->context())->allowed, $time);
        }

        foreach (['06:00', '12:00', '21:59'] as $time) {
            $this->at("2026-03-02 {$time}:00");
            $this->assertFalse($this->registry()->decide($this->context())->allowed, $time);
        }
    }

    public function test_the_policys_timezone_decides_what_the_clock_says(): void
    {
        $this->registry()->define(GovernancePolicy::make('hours')->appliesTo('*.delete')->hours('09:00', '18:00')->timezone('Europe/London'));

        // 17:30 UTC in July is 18:30 in London.
        $this->at('2026-07-01 17:30:00', 'UTC');
        $this->assertFalse($this->registry()->decide($this->context())->allowed);

        $this->at('2026-07-01 16:30:00', 'UTC');
        $this->assertTrue($this->registry()->decide($this->context())->allowed);
    }

    public function test_days_limit_the_week(): void
    {
        $this->registry()->define(GovernancePolicy::make('weekdays')->appliesTo('*.delete')->days(['mon', 'Tuesday', 'wed', 'thu', 'fri']));

        $this->at('2026-03-04 12:00:00'); // a Wednesday
        $this->assertTrue($this->registry()->decide($this->context())->allowed);

        $this->at('2026-03-07 12:00:00'); // a Saturday
        $decision = $this->registry()->decide($this->context());
        $this->assertFalse($decision->allowed);
        $this->assertStringContainsString('Saturday', (string) $decision->message);
    }

    public function test_hours_and_days_must_both_hold(): void
    {
        $this->registry()->define(GovernancePolicy::make('both')->appliesTo('*')->hours('09:00', '18:00')->days(['mon']));

        $this->at('2026-03-02 10:00:00'); // Monday, in hours
        $this->assertTrue($this->registry()->decide($this->context('orders.view'))->allowed);

        $this->at('2026-03-03 10:00:00'); // Tuesday, in hours
        $this->assertFalse($this->registry()->decide($this->context('orders.view'))->allowed);
    }

    public function test_bad_hours_days_and_timezones_are_reported_and_ignored(): void
    {
        $policy = GovernancePolicy::fromConfig('p', ['applies_to' => ['*'], 'hours' => ['9am', '5pm'], 'days' => ['funday'], 'timezone' => 'Mars/Base', 'mode' => 'maybe']);

        $this->assertCount(4, $policy->problems());
        $this->at('2026-03-02 03:00:00');
        $this->assertNull($policy->violation($this->context()), 'ignored conditions block nothing');
    }

    public function test_the_builder_refuses_bad_hours_days_and_timezones(): void
    {
        foreach ([
            fn () => GovernancePolicy::make('p')->hours('09:00', '09:00'),
            fn () => GovernancePolicy::make('p')->hours('25:00', '09:00'),
            fn () => GovernancePolicy::make('p')->days(['noday']),
            fn () => GovernancePolicy::make('p')->timezone('Nowhere/Land'),
            fn () => GovernancePolicy::make('p')->rule('Not\\A\\Class'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('should have been refused');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // ---- exemptions -----------------------------------------------------------------------------------------------

    public function test_an_exempt_role_is_never_blocked(): void
    {
        $this->roles(['admin' => ['permissions' => ['*']], 'clerk' => ['permissions' => ['orders.*']]]);
        $this->registry()->define(GovernancePolicy::make('hours')->appliesTo('*.delete')->hours('09:00', '18:00')->exemptRoles('admin'));
        $this->at('2026-03-02 23:00:00');

        $admin = $this->user(['role' => 'admin']);
        $clerk = $this->user(['role' => 'clerk']);

        $this->assertTrue($this->registry()->decide($this->context('orders.delete', $admin))->allowed);
        $this->assertFalse($this->registry()->decide($this->context('orders.delete', $clerk))->allowed);
    }

    public function test_unless_can_exempts_whoever_holds_the_permission(): void
    {
        $this->roles(['boss' => ['permissions' => ['governance.bypass']], 'clerk' => ['permissions' => ['orders.*']]]);
        config(['architect.permissions.resolver' => RolePermissionResolver::class]);
        $this->app->forgetInstance(PermissionResolver::class);

        $this->registry()->define(GovernancePolicy::make('hours')->appliesTo('*.delete')->hours('09:00', '18:00')->unlessCan('governance.bypass'));
        $this->at('2026-03-02 23:00:00');

        $this->assertTrue($this->registry()->decide($this->context('orders.delete', $this->user(['role' => 'boss'])))->allowed);
        $this->assertFalse($this->registry()->decide($this->context('orders.delete', $this->user(['role' => 'clerk'])))->allowed);
    }

    // ---- consent --------------------------------------------------------------------------------------------------

    public function test_a_policy_can_require_consent_first(): void
    {
        $consent = app(ConsentManager::class);
        $consent->define('data-processing', ['label' => 'Data processing', 'version' => '1']);
        $this->registry()->define(GovernancePolicy::make('needs-consent')->appliesTo('*.export')->requiresConsent('data-processing'));
        $user = $this->user();

        $decision = $this->registry()->decide($this->context('orders.export', $user));
        $this->assertFalse($decision->allowed);
        $this->assertStringContainsString("'data-processing'", (string) $decision->message);

        $consent->grant($user, 'data-processing');
        $this->assertTrue($this->registry()->decide($this->context('orders.export', $user))->allowed);

        $consent->define('data-processing', ['label' => 'Data processing', 'version' => '2']);
        $this->assertFalse($this->registry()->decide($this->context('orders.export', $user))->allowed, 'a new version asks again');

        $this->assertFalse($this->registry()->decide($this->context('orders.export', null))->allowed, 'a guest has consented to nothing');
    }

    // ---- rules ----------------------------------------------------------------------------------------------------

    public function test_a_rule_returns_true_false_or_a_message(): void
    {
        $this->registry()->define(GovernancePolicy::make('rule')->appliesTo('*.update')->rule(fn (GovernanceContext $c) => match ($c->resource) {
            'locked' => false,
            'frozen' => 'The ledger is frozen until month end.',
            default => true,
        })->message('Locked by policy.'));

        $this->assertTrue($this->registry()->decide($this->context('orders.update'))->allowed);
        $this->assertSame('Locked by policy.', $this->registry()->decide($this->context('locked.update'))->message);
        $this->assertSame('The ledger is frozen until month end.', $this->registry()->decide($this->context('frozen.update'))->message);
    }

    public function test_a_rule_class_in_config_is_invoked_with_the_context(): void
    {
        config(['architect.governance.policies' => ['by-class' => ['applies_to' => ['*.delete'], 'rule' => GovRuleNoFridays::class, 'message' => 'Not on Fridays.']]]);

        $this->at('2026-03-06 12:00:00'); // a Friday
        $this->assertSame('Not on Fridays.', $this->registry()->decide($this->context())->message);

        $this->at('2026-03-05 12:00:00');
        $this->assertTrue($this->registry()->decide($this->context())->allowed);
    }

    public function test_a_closure_in_config_works_but_is_reported_as_not_cacheable(): void
    {
        config(['architect.governance.policies' => ['c' => ['applies_to' => ['*'], 'rule' => fn () => false]]]);

        $this->assertFalse($this->registry()->decide($this->context())->allowed);
        $this->assertNotEmpty(array_filter($this->registry()->problems(), fn ($p) => str_contains($p, 'config:cache')));
    }

    public function test_a_rule_that_needs_a_record_is_not_asked_without_one(): void
    {
        $this->registry()->define(GovernancePolicy::make('big')->appliesTo('*.delete')->needsRecord()->rule(fn (GovernanceContext $c) => $c->record->amount < 15 ?: 'Too big to delete.'));

        $this->assertTrue($this->registry()->decide($this->context())->allowed, 'no record: not asked');
        $this->assertTrue($this->registry()->decide($this->context('orders.delete', null, GovOrder::find(1)))->allowed);
        $this->assertSame('Too big to delete.', $this->registry()->decide($this->context('orders.delete', null, GovOrder::find(2)))->message);
    }

    // ---- modes, events, definition --------------------------------------------------------------------------------

    public function test_a_blocked_action_dispatches_an_event_and_a_probe_does_not(): void
    {
        Event::fake([GovernanceActionBlocked::class]);
        $this->registry()->define(GovernancePolicy::make('no')->appliesTo('*.delete')->rule(fn () => false)->message('Nope.'));

        $this->registry()->decide($this->context(), probe: true);
        Event::assertNotDispatched(GovernanceActionBlocked::class);

        $this->registry()->decide($this->context());
        Event::assertDispatched(GovernanceActionBlocked::class, fn ($e) => $e->policy === 'no' && $e->message === 'Nope.' && $e->context->action === 'orders.delete');
    }

    public function test_report_only_logs_and_dispatches_but_allows(): void
    {
        Event::fake([GovernanceViolationReported::class]);
        Log::shouldReceive('warning')->once()->withArgs(fn ($m) => str_contains($m, "'trial'") && str_contains($m, 'orders.delete'));
        $this->registry()->define(GovernancePolicy::make('trial')->appliesTo('*.delete')->rule(fn () => false)->reportOnly());

        $this->assertTrue($this->registry()->decide($this->context())->allowed);
        Event::assertDispatched(GovernanceViolationReported::class);

        $this->assertTrue($this->registry()->decide($this->context(), probe: true)->allowed, 'a probe says nothing');
        Event::assertDispatchedTimes(GovernanceViolationReported::class, 1);
    }

    public function test_config_and_code_policies_combine_and_code_wins_by_name(): void
    {
        config(['architect.governance.policies' => ['a' => ['applies_to' => ['*'], 'rule' => fn () => false], 'b' => ['applies_to' => ['x.y']]]]);
        $registry = $this->registry();
        $this->assertSame(['a', 'b'], array_keys($registry->all()));

        $registry->define('a', ['applies_to' => ['nothing.matches']]);
        $this->assertSame(['nothing.matches'], $registry->all()['a']->patternsApplied());
        $this->assertTrue($registry->decide($this->context())->allowed);
    }

    public function test_with_no_policies_everything_is_allowed_and_nothing_is_resolved(): void
    {
        $this->assertTrue($this->registry()->isEmpty());
        $this->assertTrue($this->registry()->allows(null, GovOrderTable::definition(), 'delete'));
    }

    public function test_a_table_is_filed_under_its_model_table_name_or_its_resource(): void
    {
        $this->assertSame('gov_orders', GovernanceRegistry::resourceFor(GovOrderTable::definition()));
        $this->assertSame('orders', GovernanceRegistry::resourceFor(GovOrderNamedTable::definition()));

        $this->expectException(InvalidArgumentException::class);
        GovOrderTable::builder()->resource('bad.name');
    }

    // ---- enforcement on a table -----------------------------------------------------------------------------------

    private function blockEverything(string $pattern = '*'): void
    {
        $this->registry()->define(GovernancePolicy::make('freeze')->appliesTo($pattern)->rule(fn () => false)->message('The books are closed.'));
    }

    public function test_the_gate_refuses_with_the_policys_message(): void
    {
        $this->blockEverything('*.update');
        $gate = app(PermissionGate::class);

        try {
            $gate->assertCanActOnRecord(null, GovOrderTable::definition(), app(GovOrderModel::class), 'modify', 1);
            $this->fail('should be refused');
        } catch (GovernanceException $e) {
            $this->assertSame('The books are closed.', $e->getMessage());
            $this->assertInstanceOf(AuthorizationException::class, $e);
        }

        $gate->assertCanActOnRecord(null, GovOrderTable::definition(), app(GovOrderModel::class), 'read', 1);
        $this->addToAssertionCount(1);
    }

    public function test_the_verb_is_what_the_action_is_not_just_the_node(): void
    {
        $this->blockEverything('*.archive');
        $gate = app(PermissionGate::class);
        $def = GovOrderTable::definition();
        $model = app(GovOrderModel::class);

        // delete and archive both use the remove node, but only archive is frozen
        $gate->assertCanActOnRecord(null, $def, $model, 'remove', 1, verb: 'delete');

        $this->expectException(GovernanceException::class);
        $gate->assertCanActOnRecord(null, $def, $model, 'remove', 1, verb: 'archive');
    }

    public function test_a_blocked_view_is_a_403_for_the_whole_table(): void
    {
        $this->blockEverything('*.view');

        Livewire::test(Engine::class, ['definitionClass' => GovOrderTable::class])->assertForbidden();
    }

    public function test_delete_archive_and_restore_are_each_governed(): void
    {
        $this->blockEverything('*.delete');
        $table = fn () => Livewire::test(Engine::class, ['definitionClass' => GovOrderTable::class]);

        $table()->call('delete', 1)->assertForbidden();
        $this->assertNotNull(GovOrder::find(1), 'the record is still there');

        // archive is not delete
        $table()->call('archive', 1)->assertOk();
        $this->assertNull(GovOrder::find(1));
        $this->assertNotNull(GovOrder::withTrashed()->find(1));

        $this->registry()->define(GovernancePolicy::make('freeze2')->appliesTo('*.restore')->rule(fn () => false));
        $table()->call('restore', 1)->assertForbidden();
        $this->assertNull(GovOrder::find(1), 'still archived');
    }

    public function test_inline_edits_are_governed_as_updates(): void
    {
        $this->blockEverything('*.update');

        Livewire::test(Engine::class, ['definitionClass' => GovOrderInlineTable::class])->call('saveRow', 1, ['name' => 'Changed', 'amount' => 5])->assertForbidden();

        $this->assertSame('First', GovOrder::find(1)->name);
    }

    public function test_export_is_governed(): void
    {
        $this->blockEverything('*.export');

        Livewire::test(Engine::class, ['definitionClass' => GovOrderTable::class])->call('export', 'csv')->assertForbidden();
    }

    public function test_bulk_archive_is_governed_per_record(): void
    {
        $this->blockEverything('*.archive');
        $component = Livewire::test(Engine::class, ['definitionClass' => GovOrderTable::class]);

        $component->set('selected', [1, 2])->call('bulkAction', 'archive')->assertForbidden();

        $this->assertSame(2, GovOrder::count());
    }

    public function test_buttons_follow_governance_and_a_notice_says_why(): void
    {
        $this->blockEverything('*.create');
        $this->registry()->define(GovernancePolicy::make('no-delete')->appliesTo('*.delete')->rule(fn () => 'Deleting is paused.'));
        $html = Livewire::test(Engine::class, ['definitionClass' => GovOrderTable::class])->html();

        $this->assertStringNotContainsString("open-create', { definitionClass", $html);
        $this->assertStringContainsString("architect:open-edit', { definitionClass", $html, 'update is not frozen');
        $this->assertStringNotContainsString('Delete permanently', $html);
        $this->assertStringContainsString('data-governance-verb="create"', $html);
        $this->assertStringContainsString('The books are closed.', $html);
        $this->assertStringContainsString('Deleting is paused.', $html);
        $this->assertStringContainsString('Archive', $html);
    }

    public function test_the_notice_only_names_actions_the_table_offers(): void
    {
        $this->blockEverything('*.export');
        $def = GovOrderTable::builder()->build();
        $this->assertNotEmpty($def->exportFormats);

        $html = Livewire::test(Engine::class, ['definitionClass' => GovOrderTable::class])->html();
        $this->assertStringContainsString('data-governance-verb="export"', $html);
        $this->assertStringNotContainsString("wire:click=\"export('csv')\"", $html, 'the Export menu is withdrawn while export is blocked');
    }

    public function test_a_blocked_create_shows_its_message_in_the_form_panel(): void
    {
        $this->blockEverything('*.create');

        Livewire::test(FormPanel::class, ['definitionClass' => GovOrderTable::class])
            ->call('openCreate', GovOrderTable::class)
            ->assertForbidden();
    }

    public function test_a_submit_that_governance_refuses_says_why_and_saves_nothing(): void
    {
        $panel = Livewire::test(FormPanel::class, ['definitionClass' => GovOrderTable::class])->call('openCreate', GovOrderTable::class);

        $this->blockEverything('*.create');
        $panel->set('form.name', 'New order')->set('form.amount', 5)->call('submit')->assertSet('errorMessage', 'The books are closed.');

        $this->assertSame(2, GovOrder::count());
    }

    public function test_a_table_with_no_governance_is_unchanged(): void
    {
        $html = Livewire::test(Engine::class, ['definitionClass' => GovOrderTable::class])->html();

        $this->assertStringContainsString("open-create', { definitionClass", $html);
        $this->assertStringNotContainsString('data-governance-notices', $html);
    }

    public function test_the_doctor_reports_what_would_be_ignored(): void
    {
        config([
            'architect.governance.policies' => ['ok' => ['applies_to' => ['*.delete']], 'empty' => ['mode' => 'enforce'], 'bad name!' => ['applies_to' => ['*']], 'notarray' => 5],
            'architect.consent.policies' => ['m' => ['label' => 'M'], 'bad key!' => ['version' => '1'], 'x' => 'str'],
        ]);

        $findings = implode("\n", (new GovernanceAuditor)->findings());

        $this->assertStringContainsString("'empty' has no applies_to", $findings);
        $this->assertStringContainsString('name is not valid', $findings);
        $this->assertStringContainsString('governance.policies.notarray must be an array', $findings);
        $this->assertStringContainsString("Consent policy 'm' has no version", $findings);
        $this->assertStringContainsString('key is not valid', $findings);
        $this->assertStringContainsString('consent.policies.x must be an array', $findings);
        $this->assertStringNotContainsString("'ok'", $findings);
    }

    public function test_the_doctor_is_quiet_when_all_is_well_and_notices_a_missing_table(): void
    {
        config(['architect.governance.policies' => ['ok' => ['applies_to' => ['*.delete'], 'hours' => ['09:00', '18:00']]], 'architect.consent.policies' => ['m' => ['version' => '1']]]);
        $this->assertSame([], (new GovernanceAuditor)->findings());

        Schema::drop('architect_consents');
        $this->assertStringContainsString('architect_consents table does not exist', implode("\n", (new GovernanceAuditor)->findings()));
    }

    public function test_an_import_is_governed_as_import(): void
    {
        $this->blockEverything('*.import');
        $this->actingAs($this->user(['name' => 'importer']));

        Livewire::test(GovImportWizard::class)->call('commitImport')->assertSet('errorMessage', 'The books are closed.');

        $this->assertSame(2, GovOrder::count());
    }

    public function test_the_facade_reaches_the_registry(): void
    {
        $this->assertSame(app(GovernanceRegistry::class), Architect::governance());
        $this->assertSame(app(ConsentManager::class), Architect::consent());
    }
}

final class GovRuleNoFridays
{
    public function __invoke(GovernanceContext $context): bool
    {
        return $context->now()->dayOfWeekIso !== 5;
    }
}

final class GovImportTable extends GovOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->importable(columns: ['name'], permission: 'orders.create')->build();
    }
}

final class GovImportWizard extends ImportWizard
{
    public function mount(): void
    {
        $this->definitionClass = GovImportTable::class;
        $this->parsedRows = [['values' => ['name' => 'Imported'], 'errors' => [], 'duplicate' => false]];
        $this->validCount = 1;
        $this->step = 3;
    }
}
