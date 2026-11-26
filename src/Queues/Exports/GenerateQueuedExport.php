<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues\Exports;

use Entelechy\Architect\Queues\QueueManager;
use Entelechy\Architect\Queues\UserNotFound;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Generates one queued export. The job carries only the export's id; who asked, and what they asked for, are on the
 * architect_queued_exports row.
 */
final class GenerateQueuedExport implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** An export that failed is not run again by itself: the person is told, and can ask again. */
    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public readonly int $exportId) {}

    public function handle(ExportQueue $queue, QueueManager $manager): void
    {
        $export = QueuedExport::query()->find($this->exportId);

        if ($export === null || $export->status !== QueuedExport::QUEUED) {
            return;
        }

        $export->forceFill(['status' => QueuedExport::RUNNING, 'started_at' => now()])->save();
        $asked = null;

        try {
            $manager->run($queue->context($export), function (?Authenticatable $user) use ($queue, $export, &$asked): void {
                $asked = $user;
                $queue->generate($export, $user);
            });
        } catch (AuthorizationException|QueuedExportException|UserNotFound $e) {
            // Expected: they may no longer export this, or are gone. Nothing to retry, and nothing to report as a bug.
            $queue->fail($export, $e, $asked);
        } catch (\Throwable $e) {
            $queue->fail($export, $e, $asked);

            throw $e;
        }
    }
}
