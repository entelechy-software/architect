<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Queues;

use Entelechy\Architect\Access\Approvals\ApprovalRequest;
use Entelechy\Architect\Access\Governance\GovernancePolicy;
use Entelechy\Architect\Access\Governance\GovernanceRegistry;
use Entelechy\Architect\Access\Roles\RolePermissionResolver;
use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Notifications\Models\ArchitectProgress;
use Entelechy\Architect\Permissions\AllowAllPermissionResolver;
use Entelechy\Architect\Queues\QueuedContext;
use Entelechy\Architect\Queues\QueueManager;
use Entelechy\Architect\Queues\RunQueuedBulkAction;
use Entelechy\Architect\Queues\RunQueuedImport;
use Entelechy\Architect\Queues\TableBulkQueue;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Contracts\ArchitectBulkAction;
use Entelechy\Architect\Table\Contracts\ArchitectDataModel;
use Entelechy\Architect\Table\Import\ImportProcessor;
use Entelechy\Architect\Table\Import\Models\ImportBatch;
use Entelechy\Architect\Table\Livewire\Engine;
use Entelechy\Architect\Table\Livewire\ImportWizard;
use Entelechy\Architect\Tests\Access\AccessTestCase;
use Entelechy\Architect\Tests\Fixtures\Access\AccUser;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrder;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrderTable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;

final class QueuedWorkTest extends AccessTestCase
{
    private AccUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        app('translator')->addLines([
            'architect.queued_bulk_done' => ':done of :total records done.',
            'architect.queued_bulk_done_with_skips' => ':done of :total records done, :skipped skipped (no longer allowed).',
            'architect.queued_bulk_failed' => 'It could not be completed.',
            'architect.queued_bulk_table_missing' => 'The table this was for no longer exists.',
            'architect.queued_bulk_action_missing' => "The bulk action ':action' no longer exists on this table.",
            'architect.queued_bulk_label' => ':action: :table',
            'architect.queued_bulk_records' => 'records',
            'architect.queued_bulk_permission_lost' => 'You can no longer do this.',
            'architect.table_bulk_sign_in_required' => 'Sign in to run this on this many records: it is done in the background.',
            'architect.bulk_archive_label' => 'Archive',
            'architect.bulk_archive_success' => 'Archived :count record(s).',
        ], 'en', 'architect');

        Schema::create('gov_orders', function ($table): void {
            $table->id();
            $table->string('name');
            $table->integer('amount')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (range(1, 8) as $i) {
            GovOrder::create(['name' => 'Order '.$i, 'amount' => $i * 20]);
        }

        QueueTagAction::$seen = [];
        Storage::fake('local');
        $this->roles(['clerk' => ['permissions' => ['orders.*']], 'reader' => ['permissions' => ['orders.read']]]);
        config(['architect.permissions.resolver' => RolePermissionResolver::class]);
        $this->app->forgetInstance(PermissionResolver::class);

        $this->user = $this->user(['name' => 'Clara', 'role' => 'clerk']);
    }

    private function progress(string $like = 'bulk-'): ?ArchitectProgress
    {
        return ArchitectProgress::query()->where('key', 'like', $like.'%')->latest('id')->first();
    }

    /** Dispatches a bulk action from the table, and returns the job that was queued. */
    private function queueBulk(string $table, string $key, array $ids, ?string $reason = null): RunQueuedBulkAction
    {
        Queue::fake();
        $this->actingAs($this->user);
        Livewire::test(Engine::class, ['definitionClass' => $table])->set('selected', $ids)->call('bulkAction', $key);
        $pushed = Queue::pushed(RunQueuedBulkAction::class);
        $this->assertCount(1, $pushed, 'one job was queued');

        return $pushed->first();
    }

    private function runBulk(RunQueuedBulkAction $job): void
    {
        $job->handle(app(QueueManager::class));
    }

    // ---- settings ---------------------------------------------------------------------------------------------

    public function test_which_actions_are_queued(): void
    {
        $queue = new TableBulkQueue(5, null, null, null, 100);
        $this->assertTrue($queue->covers('archive', 6));
        $this->assertFalse($queue->covers('archive', 5), 'at the threshold is not over it');
        $this->assertFalse($queue->covers('export', 600), 'export has its own queue');

        $only = new TableBulkQueue(5, ['tag'], null, null, 100);
        $this->assertTrue($only->covers('tag', 6));
        $this->assertFalse($only->covers('archive', 600));
    }

    public function test_the_builders_validate_and_hold_their_settings(): void
    {
        $def = GovOrderTable::builder()->queueBulkActions(10, ['archive'], 'redis', 'bulk', 50)->queueImportsOver(200, 'redis', 'imports')->build();

        $this->assertSame(10, $def->bulkQueue->overRecords);
        $this->assertSame(['archive'], $def->bulkQueue->only);
        $this->assertSame(50, $def->bulkQueue->chunk);
        $this->assertSame(200, $def->importQueue->overRows);
        $this->assertSame('imports', $def->importQueue->queue);
        $this->assertNull(GovOrderTable::definition()->bulkQueue);
        $this->assertNull(GovOrderTable::definition()->importQueue);

        foreach ([fn () => GovOrderTable::builder()->queueBulkActions(0), fn () => GovOrderTable::builder()->queueBulkActions(5, null, null, null, 0), fn () => GovOrderTable::builder()->queueImportsOver(0)] as $bad) {
            try {
                $bad();
                $this->fail('refused');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // ---- bulk actions from the table --------------------------------------------------------------------------

    public function test_many_records_are_queued_and_a_few_are_done_at_once(): void
    {
        $job = $this->queueBulk(QueueBulkTable::class, 'archive', [1, 2, 3, 4, 5, 6]);

        $this->assertSame('archive', $job->key);
        $this->assertSame([1, 2, 3, 4, 5, 6], $job->ids);
        $this->assertNull($job->reason);
        $this->assertSame($this->user->id, (int) $job->context['user_id']);
        $this->assertSame(8, GovOrder::count(), 'nothing is archived until the job runs');
        $this->assertTrue(ArchitectProgress::query()->where('key', $job->progressKey)->exists(), 'the person sees it straight away');

        Queue::fake();
        $this->actingAs($this->user);
        Livewire::test(Engine::class, ['definitionClass' => QueueBulkTable::class])->set('selected', [1, 2, 3])->call('bulkAction', 'archive');
        Queue::assertNothingPushed();
        $this->assertSame(5, GovOrder::count(), 'three are done in the request');
    }

    public function test_the_message_says_it_is_in_the_background(): void
    {
        Queue::fake();
        $this->actingAs($this->user);

        $component = Livewire::test(Engine::class, ['definitionClass' => QueueBulkTable::class])->set('selected', [1, 2, 3, 4, 5, 6])->call('bulkAction', 'archive');

        $this->assertStringContainsString('6 records are being processed in the background', (string) $component->get('bulkMessage'));
        $component->assertSet('bulkError', null);
    }

    public function test_only_the_named_actions_are_queued(): void
    {
        Queue::fake();
        $this->actingAs($this->user);

        Livewire::test(Engine::class, ['definitionClass' => QueueBulkOnlyTable::class])->set('selected', [1, 2, 3, 4, 5, 6])->call('bulkAction', 'archive');

        Queue::assertNothingPushed();
        $this->assertSame(2, GovOrder::count(), 'archive is not in the list, so it ran in the request');
    }

    public function test_a_guest_cannot_queue(): void
    {
        Queue::fake();
        config(['architect.permissions.resolver' => AllowAllPermissionResolver::class]);
        $this->app->forgetInstance(PermissionResolver::class);

        $component = Livewire::test(Engine::class, ['definitionClass' => QueueBulkTable::class])->set('selected', [1, 2, 3, 4, 5, 6])->call('bulkAction', 'archive');

        $this->assertStringContainsString('Sign in', (string) $component->get('bulkError'));
        Queue::assertNothingPushed();
    }

    public function test_records_held_for_approval_become_requests_and_only_the_rest_is_queued(): void
    {
        Queue::fake();
        $this->actingAs($this->user);

        // amounts are 20..160; anything over 100 is held
        Livewire::test(Engine::class, ['definitionClass' => QueueApprovalTable::class])->set('selected', [1, 2, 3, 4, 5, 6, 7, 8])->call('bulkAction', 'archive');

        $job = Queue::pushed(RunQueuedBulkAction::class)->first();
        $this->assertSame([1, 2, 3, 4, 5], $job->ids);
        $this->assertSame(3, ApprovalRequest::count(), 'records 6, 7 and 8 wait for an approver');
    }

    // ---- the job ----------------------------------------------------------------------------------------------

    public function test_the_job_does_the_work_in_chunks_and_reports_progress(): void
    {
        $job = $this->queueBulk(QueueBulkTable::class, 'archive', [1, 2, 3, 4, 5, 6]);
        $this->runBulk($job);

        $this->assertSame(2, GovOrder::count());
        $progress = ArchitectProgress::query()->where('key', $job->progressKey)->first();
        $this->assertSame(ArchitectProgress::COMPLETED, $progress->status);
        $this->assertSame('6 of 6 records done.', $progress->message);
        $this->assertSame('Archive: Queue bulk', $progress->label);
        $this->assertSame($this->user->id, $progress->recipient_id);
    }

    public function test_your_own_bulk_actions_run_from_their_key(): void
    {
        $job = $this->queueBulk(QueueTagTable::class, 'tag', [1, 2, 3, 4, 5]);
        $this->runBulk($job);

        $this->assertSame([[1, 2], [3, 4], [5]], QueueTagAction::$seen, 'handled in chunks of two');
        $this->assertSame('5 of 5 records done.', $this->progress()->message);
    }

    public function test_rights_are_decided_again_per_record_and_skipped_ones_are_counted(): void
    {
        $job = $this->queueBulk(QueuePolicyBulkTable::class, 'archive', [1, 2, 3, 4, 5, 6]);
        // while the job waits, the policy changes: orders of 100 or more (ids 5 and 6) can no longer be deleted
        QueueBulkPolicy::$strict = true;
        $this->runBulk($job);
        QueueBulkPolicy::$strict = false;

        $this->assertSame(4, GovOrder::onlyTrashed()->count());
        $this->assertSame('4 of 6 records done, 2 skipped (no longer allowed).', $this->progress()->message);
        $this->assertNotNull(GovOrder::find(5));
    }

    public function test_the_node_is_decided_again_when_the_job_runs(): void
    {
        $job = $this->queueBulk(QueueBulkTable::class, 'archive', [1, 2, 3, 4, 5, 6]);
        $this->user->update(['role' => 'reader']);

        $this->runBulk($job);

        $this->assertSame(8, GovOrder::count());
        $this->assertSame(ArchitectProgress::FAILED, $this->progress()->status);
        $this->assertSame('You can no longer do this.', $this->progress()->message);
    }

    public function test_governance_is_decided_again_when_the_job_runs(): void
    {
        $job = $this->queueBulk(QueueTagTable::class, 'tag', [1, 2, 3, 4, 5]);
        app(GovernanceRegistry::class)->define(GovernancePolicy::make('no-tags')->appliesTo('*.tag')->rule(fn () => false)->message('Tagging is paused.'));

        $this->runBulk($job);

        $this->assertSame([], QueueTagAction::$seen);
        $this->assertSame('Tagging is paused.', $this->progress()->message);
    }

    public function test_an_action_that_is_gone_or_a_user_who_is_gone_stops_the_job_quietly(): void
    {
        $job = $this->queueBulk(QueueBulkTable::class, 'archive', [1, 2, 3, 4, 5, 6]);
        $gone = new RunQueuedBulkAction(QueueBulkTable::class, 'nope', [1], null, $job->context, 'bulk-test-1');
        $this->runBulk($gone);
        $this->assertStringContainsString("'nope' no longer exists", (string) ArchitectProgress::query()->where('key', 'bulk-test-1')->first()->message);

        $this->user->delete();
        $this->runBulk($job);
        $this->assertSame(8, GovOrder::count(), 'nothing is done for someone who is gone');
    }

    public function test_an_action_that_reports_failure_stops_the_job(): void
    {
        QueueTagAction::$fail = true;
        $job = $this->queueBulk(QueueTagTable::class, 'tag', [1, 2, 3, 4, 5]);
        $this->runBulk($job);
        QueueTagAction::$fail = false;

        $this->assertSame(ArchitectProgress::FAILED, $this->progress()->status);
        $this->assertSame('Could not tag.', $this->progress()->message);
        $this->assertSame([[1, 2]], QueueTagAction::$seen, 'it stopped at the first failing chunk');
    }

    public function test_an_unexpected_error_is_reported_and_thrown_for_the_queue(): void
    {
        QueueTagAction::$boom = true;
        $job = $this->queueBulk(QueueTagTable::class, 'tag', [1, 2, 3, 4, 5]);

        try {
            $this->runBulk($job);
            $this->fail('rethrown');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        } finally {
            QueueTagAction::$boom = false;
        }

        $this->assertSame('It could not be completed.', $this->progress()->message);
    }

    // ---- imports ----------------------------------------------------------------------------------------------

    private function rows(int $n): array
    {
        return array_map(fn (int $i): array => ['values' => ['name' => 'Imported '.$i, 'amount' => (string) ($i * 5)], 'errors' => [], 'duplicate' => false], range(1, $n));
    }

    private function wizard(int $rows, string $table = QueueImportTable::class)
    {
        $this->actingAs($this->user);
        QueueImportWizard::$table = $table;
        QueueImportWizard::$rows = $this->rows($rows);

        return Livewire::test(QueueImportWizard::class);
    }

    public function test_a_big_import_is_queued_with_its_rows_kept_in_a_file(): void
    {
        Queue::fake();

        $wizard = $this->wizard(6)->call('commitImport');

        $wizard->assertSet('step', 4);
        $this->assertStringContainsString('6 row(s) are being imported in the background', (string) $wizard->get('successMessage'));
        Queue::assertPushed(RunQueuedImport::class, function (RunQueuedImport $job): bool {
            Storage::disk('local')->assertExists($job->path);
            $this->assertCount(6, json_decode((string) Storage::disk('local')->get($job->path), true));

            return $job->definitionClass === QueueImportTable::class && $job->context['user_id'] === (string) $this->user->id;
        });
        $this->assertSame(8, GovOrder::count(), 'nothing is imported until the job runs');
        $this->assertSame(0, ImportBatch::count());
    }

    public function test_a_small_import_is_committed_at_once(): void
    {
        Queue::fake();

        $this->wizard(3)->call('commitImport')->assertSet('step', 4);

        Queue::assertNothingPushed();
        $this->assertSame(11, GovOrder::count());
    }

    private function runImport(): RunQueuedImport
    {
        Queue::fake();
        $this->wizard(6)->call('commitImport');
        $job = Queue::pushed(RunQueuedImport::class)->first();
        $job->handle(app(QueueManager::class), app(ImportProcessor::class));

        return $job;
    }

    public function test_the_job_commits_the_import_as_the_wizard_would(): void
    {
        $job = $this->runImport();

        $this->assertSame(14, GovOrder::count());
        $batch = ImportBatch::first();
        $this->assertSame(6, $batch->imported_rows);
        $progress = ArchitectProgress::query()->where('key', $job->progressKey)->first();
        $this->assertSame(ArchitectProgress::COMPLETED, $progress->status);
        $this->assertSame('6 rows imported', $progress->message);
        Storage::disk('local')->assertMissing($job->path);
    }

    public function test_on_the_sync_queue_the_finished_progress_is_not_overwritten_by_the_start(): void
    {
        config(['queue.default' => 'sync']);

        $this->actingAs($this->user);
        Livewire::test(Engine::class, ['definitionClass' => QueueBulkTable::class])->set('selected', [1, 2, 3, 4, 5, 6])->call('bulkAction', 'archive');
        $bulk = ArchitectProgress::query()->where('key', 'like', 'bulk-%')->get();

        $this->assertCount(1, $bulk);
        $this->assertSame(ArchitectProgress::COMPLETED, $bulk->first()->status);

        $this->wizard(6)->call('commitImport');
        $import = ArchitectProgress::query()->where('key', 'like', 'import-%')->get();

        $this->assertCount(1, $import);
        $this->assertSame(ArchitectProgress::COMPLETED, $import->first()->status);
        $this->assertSame('6 rows imported', $import->first()->message);
    }

    public function test_an_import_is_decided_again_when_the_job_runs(): void
    {
        Queue::fake();
        $this->wizard(6)->call('commitImport');
        $job = Queue::pushed(RunQueuedImport::class)->first();
        $this->user->update(['role' => 'reader']);

        $job->handle(app(QueueManager::class), app(ImportProcessor::class));

        $this->assertSame(8, GovOrder::count());
        $this->assertSame('You can no longer import into this table.', ArchitectProgress::query()->where('key', $job->progressKey)->first()->message);
        Storage::disk('local')->assertMissing($job->path);
    }

    public function test_a_governed_import_does_not_run(): void
    {
        Queue::fake();
        $this->wizard(6)->call('commitImport');
        $job = Queue::pushed(RunQueuedImport::class)->first();
        app(GovernanceRegistry::class)->define(GovernancePolicy::make('no-imports')->appliesTo('*.import')->rule(fn () => false)->message('Imports are paused.'));

        $job->handle(app(QueueManager::class), app(ImportProcessor::class));

        $this->assertSame(8, GovOrder::count());
        $this->assertSame('Imports are paused.', ArchitectProgress::query()->where('key', $job->progressKey)->first()->message);
    }

    public function test_a_missing_rows_file_is_reported(): void
    {
        Queue::fake();
        $this->wizard(6)->call('commitImport');
        $job = Queue::pushed(RunQueuedImport::class)->first();
        Storage::disk('local')->delete($job->path);

        $job->handle(app(QueueManager::class), app(ImportProcessor::class));

        $this->assertStringContainsString('no longer available', (string) ArchitectProgress::query()->where('key', $job->progressKey)->first()->message);
    }

    public function test_queue_manager_routes_a_job_by_settings(): void
    {
        config(['architect.queues.connection' => 'database', 'architect.queues.queue' => 'architect']);
        $job = new RunQueuedBulkAction('X', 'k', [], null, QueuedContext::fromArray(null)->toArray(), 'p');
        app(QueueManager::class)->route($job);

        $this->assertSame('database', $job->connection);
        $this->assertSame('architect', $job->queue);

        $other = new RunQueuedBulkAction('X', 'k', [], null, [], 'p');
        app(QueueManager::class)->route($other, 'redis', 'slow');
        $this->assertSame('redis', $other->connection);
        $this->assertSame('slow', $other->queue);
    }
}

class QueueBulkTable extends GovOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return static::builder()->title('Queue bulk')->queueBulkActions(5, chunk: 2)->build();
    }
}

final class QueueBulkOnlyTable extends QueueBulkTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->title('Queue bulk')->queueBulkActions(5, ['tag'])->build();
    }
}

final class QueueTagTable extends QueueBulkTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->title('Queue bulk')->bulkAction(new QueueTagAction)->queueBulkActions(4, chunk: 2)->build();
    }
}

final class QueueApprovalTable extends QueueBulkTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->title('Queue bulk')->queueBulkActions(4)
            ->requiresApproval(fn ($order) => (int) $order->amount > 100, 'orders.approve')->build();
    }
}

final class QueuePolicyBulkTable extends QueueBulkTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->title('Queue bulk')->queueBulkActions(5, chunk: 10)->policy(QueueBulkPolicy::class)->build();
    }
}

final class QueueBulkPolicy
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

    public static bool $strict = false;

    public function delete(?AccUser $user, GovOrder $order): bool
    {
        return ! self::$strict || $order->amount < 100;
    }
}

final class QueueImportTable extends GovOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->title('Queue import')
            ->importable(columns: ['name', 'amount'], permission: 'orders.create', maxRecordsPerBatch: 1000)
            ->queueImportsOver(5)->build();
    }
}

final class QueueImportWizard extends ImportWizard
{
    /** @var class-string */
    public static string $table = QueueImportTable::class;

    /** @var list<array<string, mixed>> */
    public static array $rows = [];

    public function mount(): void
    {
        $this->definitionClass = self::$table;
        $this->parsedRows = self::$rows;
        $this->validCount = count(self::$rows);
        $this->step = 3;
    }
}

final class QueueTagAction implements ArchitectBulkAction
{
    /** @var list<list<int>> */
    public static array $seen = [];

    public static bool $fail = false;

    public static bool $boom = false;

    public function getKey(): string
    {
        return 'tag';
    }

    public function getLabel(): string
    {
        return 'Tag';
    }

    public function icon(): ?string
    {
        return null;
    }

    public function color(): string
    {
        return 'primary';
    }

    public function confirm(): ?string
    {
        return null;
    }

    public function requiresReason(): bool
    {
        return false;
    }

    public function requiresPhrase(): bool
    {
        return false;
    }

    public function getPhrase(): ?string
    {
        return null;
    }

    public function permissionNode(): ?string
    {
        return null;
    }

    public function handle(array $selectedIds, ArchitectDataModel $dataModel, ?string $reason = null): array
    {
        if (self::$boom) {
            throw new \RuntimeException('boom');
        }

        self::$seen[] = array_values($selectedIds);

        return self::$fail ? ['success' => false, 'message' => 'Could not tag.', 'count' => 0] : ['success' => true, 'message' => 'Tagged', 'count' => count($selectedIds)];
    }
}
