<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Queues;

use Entelechy\Architect\Access\Governance\GovernancePolicy;
use Entelechy\Architect\Access\Governance\GovernanceRegistry;
use Entelechy\Architect\Access\Roles\RolePermissionResolver;
use Entelechy\Architect\Architect;
use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Notifications\Models\ArchitectProgress;
use Entelechy\Architect\Permissions\AllowAllPermissionResolver;
use Entelechy\Architect\Queues\Events\QueuedExportCompleted;
use Entelechy\Architect\Queues\Events\QueuedExportFailed;
use Entelechy\Architect\Queues\Exports\ExportQueue;
use Entelechy\Architect\Queues\Exports\ExportReady;
use Entelechy\Architect\Queues\Exports\GenerateQueuedExport;
use Entelechy\Architect\Queues\Exports\QueuedExport;
use Entelechy\Architect\Queues\Exports\QueuedExportException;
use Entelechy\Architect\Queues\QueuedContext;
use Entelechy\Architect\Queues\QueueManager;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Livewire\Engine;
use Entelechy\Architect\Table\QueryContext;
use Entelechy\Architect\Tests\Access\AccessTestCase;
use Entelechy\Architect\Tests\Fixtures\Access\AccNotifiableUser;
use Entelechy\Architect\Tests\Fixtures\Access\AccUser;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrder;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrderTable;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

final class QueuedExportsTest extends AccessTestCase
{
    private AccUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        app('translator')->addLines([
            'architect.export_progress_label' => 'Exporting :title',
            'architect.export_progress_data' => 'data',
            'architect.table_export_preparing' => 'Your export of :count rows is being prepared. You will be told when it is ready to download.',
        ], 'en', 'architect');

        Schema::create('gov_orders', function ($table): void {
            $table->id();
            $table->string('name');
            $table->integer('amount')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (range(1, 12) as $i) {
            GovOrder::create(['name' => 'Order '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'amount' => $i * 10]);
        }

        Storage::fake('local');
        $this->roles(['clerk' => ['permissions' => ['orders.*']]]);
        config(['architect.permissions.resolver' => RolePermissionResolver::class]);
        $this->app->forgetInstance(PermissionResolver::class);

        $this->user = $this->user(['name' => 'Clara', 'role' => 'clerk']);
    }

    private function queue(): ExportQueue
    {
        return app(ExportQueue::class);
    }

    private function context(array $filters = [], string $search = ''): QueryContext
    {
        return ExportQueue::queryFromArray(QueueTable::definition(), ['search' => $search, 'filters' => $filters, 'sortColumn' => 'id', 'sortDirection' => 'asc']);
    }

    /** Queues an export and runs its job, as a worker would. */
    private function export(string $format = 'csv', ?array $ids = null, ?AccUser $user = null, string $table = QueueTable::class, string $search = ''): QueuedExport
    {
        Queue::fake();
        $export = $this->queue()->queue($table, $table::definition(), $format, $this->context(search: $search), $ids, $user ?? $this->user);
        Queue::assertPushed(GenerateQueuedExport::class);

        return $this->runJob($export);
    }

    private function runJob(QueuedExport $export): QueuedExport
    {
        try {
            (new GenerateQueuedExport($export->id))->handle($this->queue(), app(QueueManager::class));
        } catch (\Throwable) {
            // an unexpected failure is rethrown for the queue; the export row says what happened
        }

        return $export->fresh();
    }

    private function contents(QueuedExport $export): string
    {
        return (string) Storage::disk('local')->get((string) $export->path);
    }

    // ---- deciding ---------------------------------------------------------------------------------------------

    public function test_only_a_table_that_asks_and_only_over_its_threshold_is_queued(): void
    {
        $def = QueueTable::definition();

        $this->assertFalse($this->queue()->shouldQueue($def, 'csv', 5), 'at the threshold is not over it');
        $this->assertTrue($this->queue()->shouldQueue($def, 'csv', 6));
        $this->assertTrue($this->queue()->shouldQueue($def, 'excel', 6));
        $this->assertTrue($this->queue()->shouldQueue($def, 'pdf', 6));
        $this->assertFalse($this->queue()->shouldQueue($def, 'print', 600), 'print is the browser');
        $this->assertFalse($this->queue()->shouldQueue(GovOrderTable::definition(), 'csv', 600), 'a table that did not ask');
    }

    public function test_the_builder_holds_its_settings_and_refuses_nonsense(): void
    {
        $def = GovOrderTable::builder()->queueWhenOverRows(100, 'redis', 'exports', ['mail', 'database'])->build();

        $this->assertSame(100, $def->exportQueue->overRows);
        $this->assertSame('redis', $def->exportQueue->connection);
        $this->assertSame('exports', $def->exportQueue->queue);
        $this->assertSame(['mail', 'database'], $def->exportQueue->notify);
        $this->assertNull(GovOrderTable::definition()->exportQueue);
        $this->assertSame(5000, GovOrderTable::builder()->queueWhenOverRows()->build()->exportQueue->overRows);

        $this->expectException(InvalidArgumentException::class);
        GovOrderTable::builder()->queueWhenOverRows(0);
    }

    // ---- from the table ---------------------------------------------------------------------------------------

    public function test_a_big_export_is_queued_instead_of_streamed(): void
    {
        Queue::fake();
        $this->actingAs($this->user);

        $component = Livewire::test(Engine::class, ['definitionClass' => QueueTable::class])->call('export', 'csv');

        $component->assertSet('bulkError', null);
        $this->assertStringContainsString('12 rows is being prepared', (string) $component->get('bulkMessage'));
        Queue::assertPushed(GenerateQueuedExport::class);
        $export = QueuedExport::first();
        $this->assertSame(QueuedExport::QUEUED, $export->status);
        $this->assertSame($this->user->id, (int) $export->user_id);
        $this->assertSame('csv', $export->format);
    }

    public function test_a_small_export_still_streams(): void
    {
        Queue::fake();
        $this->actingAs($this->user);

        // choosing three rows is under the threshold of five
        $response = Livewire::test(Engine::class, ['definitionClass' => QueueTable::class])->call('export', 'csv', [1, 2, 3]);

        Queue::assertNothingPushed();
        $this->assertSame(0, QueuedExport::count());
        $response->assertSet('bulkMessage', null);
    }

    public function test_chosen_rows_over_the_threshold_are_queued(): void
    {
        Queue::fake();
        $this->actingAs($this->user);

        Livewire::test(Engine::class, ['definitionClass' => QueueTable::class])->call('export', 'csv', [1, 2, 3, 4, 5, 6]);

        $this->assertSame([1, 2, 3, 4, 5, 6], QueuedExport::first()->selected_ids);
    }

    public function test_the_queue_goes_where_the_table_says(): void
    {
        Queue::fake();
        $this->actingAs($this->user);

        Livewire::test(Engine::class, ['definitionClass' => QueueOnTable::class])->call('export', 'csv');

        Queue::assertPushedOn('exports', GenerateQueuedExport::class, fn ($job) => $job->connection === 'database');
    }

    public function test_someone_signed_out_is_told_to_sign_in_and_nothing_is_queued(): void
    {
        Queue::fake();

        $this->expectException(QueuedExportException::class);
        $this->queue()->queue(QueueTable::class, QueueTable::definition(), 'csv', $this->context(), null, null);
    }

    public function test_a_guest_is_told_to_sign_in_when_the_export_is_too_big_to_stream(): void
    {
        Queue::fake();
        config(['architect.permissions.resolver' => AllowAllPermissionResolver::class]);
        $this->app->forgetInstance(PermissionResolver::class);

        Livewire::test(Engine::class, ['definitionClass' => QueueTable::class])
            ->call('export', 'csv')
            ->assertSet('bulkError', 'Sign in to export this many rows: the file is prepared in the background and kept for you.');

        Queue::assertNothingPushed();
        $this->assertSame(0, QueuedExport::count());
    }

    // ---- the job ----------------------------------------------------------------------------------------------

    public function test_the_job_writes_the_file_and_records_it(): void
    {
        Event::fake([QueuedExportCompleted::class]);
        $export = $this->export();

        $this->assertSame(QueuedExport::COMPLETED, $export->status);
        $this->assertSame(12, $export->row_count);
        $this->assertSame('local', $export->disk);
        $this->assertMatchesRegularExpression('#^architect/exports/[0-9A-Z]{26}/queue-orders-\d{8}-\d{6}\.csv$#i', $export->path);
        $this->assertGreaterThan(0, $export->size);
        $this->assertNotNull($export->completed_at);
        $this->assertTrue($export->expires_at->isFuture());
        Storage::disk('local')->assertExists($export->path);

        $rows = array_map('str_getcsv', array_filter(explode("\n", trim($this->contents($export)))));
        $this->assertSame(['ID', 'Name', 'Amount'], $rows[0]);
        $this->assertCount(13, $rows);
        $this->assertSame(['1', 'Order 01', '10'], $rows[1]);
        Event::assertDispatched(QueuedExportCompleted::class);
    }

    public function test_the_search_and_the_chosen_rows_are_honoured(): void
    {
        $found = $this->export(search: 'Order 0');
        $this->assertSame(9, $found->row_count, 'Order 01 to Order 09');

        $chosen = $this->export(ids: [2, 4, 6]);
        $this->assertSame(3, $chosen->row_count);
        $this->assertStringContainsString('Order 04', $this->contents($chosen));
        $this->assertStringNotContainsString('Order 05', $this->contents($chosen));
    }

    public function test_html_is_written_too_and_pdf_is_html(): void
    {
        $html = $this->export('html');
        $this->assertStringContainsString('<td>Order 03</td>', $this->contents($html));
        $this->assertStringEndsWith('.html', (string) $html->filename);

        $pdf = $this->export('pdf');
        $this->assertSame('html', $pdf->format);
    }

    public function test_excel_is_stored_through_maatwebsite(): void
    {
        Excel::fake();
        $export = $this->export('excel');

        $this->assertSame('excel', $export->format);
        Excel::assertStored($export->path, 'local');
    }

    public function test_the_row_policy_applies_to_a_queued_export(): void
    {
        $viewer = $this->user(['name' => 'Vic', 'role' => 'clerk']);
        $export = $this->export(table: QueuePolicyTable::class, user: $viewer);

        $this->assertStringNotContainsString('Order 12', $this->contents($export), 'amount 120 is not viewable');
        $this->assertSame(9, $export->row_count);
    }

    public function test_the_cap_is_the_configured_maximum(): void
    {
        config(['architect.queues.exports.max_rows' => 4]);

        $this->assertSame(4, $this->export()->row_count);
    }

    // ---- who it runs as, and what they may do now ---------------------------------------------------------------

    public function test_permission_is_decided_again_when_the_job_runs(): void
    {
        Event::fake([QueuedExportFailed::class]);
        Queue::fake();
        $export = $this->queue()->queue(QueueTable::class, QueueTable::definition(), 'csv', $this->context(), null, $this->user);
        $this->user->update(['role' => 'nobody']);

        $export = $this->runJob($export);

        $this->assertSame(QueuedExport::FAILED, $export->status);
        $this->assertNull($export->path);
        $this->assertStringContainsString('orders.read', (string) $export->error);
        Event::assertDispatched(QueuedExportFailed::class);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_governance_is_decided_again_when_the_job_runs(): void
    {
        Queue::fake();
        $export = $this->queue()->queue(QueueTable::class, QueueTable::definition(), 'csv', $this->context(), null, $this->user);
        app(GovernanceRegistry::class)->define(GovernancePolicy::make('no-exports')->appliesTo('*.export')->rule(fn () => false)->message('Exports are paused.'));

        $export = $this->runJob($export);

        $this->assertSame(QueuedExport::FAILED, $export->status);
        $this->assertSame('Exports are paused.', $export->error);
    }

    public function test_a_user_who_is_gone_stops_the_job(): void
    {
        Queue::fake();
        $export = $this->queue()->queue(QueueTable::class, QueueTable::definition(), 'csv', $this->context(), null, $this->user);
        $this->user->delete();

        $export = $this->runJob($export);

        $this->assertSame(QueuedExport::FAILED, $export->status);
        $this->assertStringContainsString('can no longer be found', (string) $export->error);
    }

    public function test_the_job_runs_as_the_user_and_leaves_nobody_signed_in(): void
    {
        $signedIn = null;
        $manager = app(QueueManager::class);
        $context = $manager->capture($this->user);

        $manager->run($context, function ($user) use (&$signedIn): void {
            $signedIn = auth()->id();
            $this->assertSame($this->user->id, $user->id);
        });

        $this->assertSame($this->user->id, $signedIn);
        $this->assertNull(auth()->id());
    }

    public function test_your_own_context_is_carried_into_the_job(): void
    {
        $seen = null;
        $manager = app(QueueManager::class);
        $manager->captureUsing(fn () => ['tenant' => 'acme', 'locale' => 'fr']);
        $manager->restoreUsing(function (array $context) use (&$seen): void {
            $seen = $context;
        });

        $captured = $manager->capture($this->user);
        $this->assertSame(['tenant' => 'acme', 'locale' => 'fr'], $captured->extra);

        $round = QueuedContext::fromArray($captured->toArray());
        $manager->run($round, fn () => null);

        $this->assertSame(['tenant' => 'acme', 'locale' => 'fr'], $seen);
    }

    public function test_users_who_are_not_models_can_be_found_with_a_resolver(): void
    {
        $manager = app(QueueManager::class);
        $guest = new GenericUser(['id' => 77, 'name' => 'Generic']);
        $context = $manager->capture($guest);

        $this->assertSame(GenericUser::class, $context->userType);
        $this->assertNull($manager->userFor($context), 'no way to load it by default');

        $manager->resolveUserUsing(fn (string $type, string $id) => $type === GenericUser::class ? new GenericUser(['id' => (int) $id, 'name' => 'Generic']) : null);
        $this->assertSame(77, $manager->userFor($context)->getAuthIdentifier());
    }

    public function test_work_started_by_no_one_runs_as_no_one(): void
    {
        $ran = false;
        app(QueueManager::class)->run(QueuedContext::fromArray(null), function ($user) use (&$ran): void {
            $ran = $user === null;
        });

        $this->assertTrue($ran);
    }

    public function test_an_unexpected_failure_is_recorded_and_rethrown_for_the_queue(): void
    {
        Queue::fake();
        $export = $this->queue()->queue(QueueTable::class, QueueTable::definition(), 'csv', $this->context(), null, $this->user);
        config(['architect.queues.exports.disk' => 'no-such-disk']);

        try {
            (new GenerateQueuedExport($export->id))->handle($this->queue(), app(QueueManager::class));
            $this->fail('rethrown');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(QueuedExport::FAILED, $export->fresh()->status);
    }

    public function test_a_job_only_runs_an_export_that_is_waiting(): void
    {
        $export = $this->export();
        $path = $export->path;

        (new GenerateQueuedExport($export->id))->handle($this->queue(), app(QueueManager::class));
        (new GenerateQueuedExport(9999))->handle($this->queue(), app(QueueManager::class));

        $this->assertSame($path, $export->fresh()->path, 'a second run changes nothing');
    }

    // ---- telling the person -----------------------------------------------------------------------------------

    public function test_progress_is_reported_and_ends_with_a_download_link(): void
    {
        $export = $this->export();
        $progress = ArchitectProgress::query()->where('key', 'export-'.$export->id)->first();

        $this->assertSame($this->user->id, $progress->recipient_id);
        $this->assertSame(ArchitectProgress::COMPLETED, $progress->status);
        $this->assertSame('12 rows ready', $progress->message);
        $this->assertSame(route('architect.exports.download', $export->id), $progress->action_url);
    }

    public function test_on_the_sync_queue_the_finished_progress_is_not_overwritten_by_the_start(): void
    {
        config(['queue.default' => 'sync']);

        $export = $this->queue()->queue(QueueTable::class, QueueTable::definition(), 'csv', $this->context(), null, $this->user)->fresh();
        $progress = ArchitectProgress::query()->where('key', 'export-'.$export->id)->get();

        $this->assertSame(QueuedExport::COMPLETED, $export->status);
        $this->assertCount(1, $progress);
        $this->assertSame(ArchitectProgress::COMPLETED, $progress->first()->status);
        $this->assertSame(route('architect.exports.download', $export->id), $progress->first()->action_url);
    }

    public function test_a_failure_is_reported_as_progress_too(): void
    {
        Queue::fake();
        $export = $this->queue()->queue(QueueTable::class, QueueTable::definition(), 'csv', $this->context(), null, $this->user);
        $this->user->update(['role' => 'nobody']);
        $export = $this->runJob($export);

        $this->assertTrue(ArchitectProgress::query()->where('key', 'export-'.$export->id)->first()->isFailed());
    }

    public function test_a_notification_is_sent_when_the_table_asks_and_the_user_can_be_notified(): void
    {
        Notification::fake();
        $user = AccNotifiableUser::create(['name' => 'Nora', 'role' => 'clerk']);

        $this->export(user: $user);
        Notification::assertSentTo($user, ExportReady::class, fn ($n, array $channels) => $channels === ['mail']);

        Notification::fake();
        $this->export(table: QueueQuietTable::class, user: $user);
        Notification::assertNothingSent();
    }

    public function test_the_mail_links_to_the_download_and_says_how_long_it_is_kept(): void
    {
        $user = AccNotifiableUser::create(['name' => 'Nora', 'role' => 'clerk']);
        $export = $this->export(user: $user);

        $mail = (new ExportReady($export, 'Exporting Orders', ['mail']))->toMail($user);

        $this->assertSame('Exporting Orders is ready', $mail->subject);
        $this->assertSame(route('architect.exports.download', $export->id), $mail->actionUrl);
        $this->assertStringContainsString('12 rows', $mail->introLines[0]);
        $this->assertStringContainsString('days', $mail->outroLines[0]);
    }

    public function test_a_user_who_cannot_be_notified_is_not_an_error(): void
    {
        $export = $this->export();

        $this->assertSame(QueuedExport::COMPLETED, $export->status);
    }

    // ---- downloading ------------------------------------------------------------------------------------------

    public function test_the_person_who_asked_can_download_it(): void
    {
        $export = $this->export();

        $response = $this->actingAs($this->user)->get(route('architect.exports.download', $export->id));

        $response->assertOk();
        $response->assertDownload($export->filename);
        $this->assertSame(1, $export->fresh()->download_count);
        $this->assertNotNull($export->fresh()->downloaded_at);
    }

    public function test_nobody_else_can_download_it_and_cannot_tell_it_exists(): void
    {
        $export = $this->export();
        $other = $this->user(['name' => 'Other', 'role' => 'clerk']);

        $this->actingAs($other)->get(route('architect.exports.download', $export->id))->assertNotFound();
        $this->actingAs($other)->get(route('architect.exports.download', 99999))->assertNotFound();
        $this->assertSame(0, $export->fresh()->download_count);
    }

    public function test_an_expired_or_missing_file_is_gone(): void
    {
        $export = $this->export();
        $export->update(['expires_at' => now()->subMinute()]);
        $this->actingAs($this->user)->get(route('architect.exports.download', $export->id))->assertStatus(410);

        $export->update(['expires_at' => now()->addDay()]);
        Storage::disk('local')->delete($export->path);
        $this->actingAs($this->user)->get(route('architect.exports.download', $export->id))->assertStatus(410);
    }

    public function test_a_link_is_not_a_standing_permission(): void
    {
        $export = $this->export();
        $this->user->update(['role' => 'nobody']);

        $this->actingAs($this->user->fresh())->get(route('architect.exports.download', $export->id))->assertForbidden();

        $this->user->update(['role' => 'clerk']);
        app(GovernanceRegistry::class)->define(GovernancePolicy::make('no-exports')->appliesTo('*.export')->rule(fn () => false));
        $this->actingAs($this->user->fresh())->get(route('architect.exports.download', $export->id))->assertForbidden();
    }

    // ---- keeping and pruning ----------------------------------------------------------------------------------

    public function test_pruning_removes_expired_files_and_keeps_the_rest(): void
    {
        $old = $this->export();
        $new = $this->export();
        $old->update(['expires_at' => now()->subDay()]);

        $this->artisan('architect:exports:prune')->expectsOutput('1 expired export removed.')->assertSuccessful();

        Storage::disk('local')->assertMissing($old->path);
        Storage::disk('local')->assertExists($new->path);
        $this->assertSame(QueuedExport::EXPIRED, $old->fresh()->status);
        $this->assertSame(QueuedExport::COMPLETED, $new->fresh()->status);
        $this->assertCount(1, Storage::disk('local')->directories('architect/exports'), 'the expired export\'s folder is removed too');
    }

    public function test_the_facade_reaches_the_queue_manager(): void
    {
        $this->assertSame(app(QueueManager::class), Architect::queues());
    }
}

class QueueTable extends GovOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return static::builder()->title('Queue orders')->queueWhenOverRows(5)->build();
    }
}

final class QueueQuietTable extends QueueTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->title('Queue orders')->queueWhenOverRows(5, notify: [])->build();
    }
}

final class QueueOnTable extends QueueTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->title('Queue orders')->queueWhenOverRows(5, 'database', 'exports')->build();
    }
}

final class QueuePolicyTable extends QueueTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->title('Queue orders')->queueWhenOverRows(5)->policy(QueueOrderPolicy::class)->build();
    }
}

final class QueueOrderPolicy
{
    public function viewAny(?AccUser $user): bool
    {
        return true;
    }

    public function view(?AccUser $user, GovOrder $order): bool
    {
        return $order->amount < 100;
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
}
