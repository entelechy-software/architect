<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues;

use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Import\ImportProcessor;
use Entelechy\Architect\Table\Permissions\PermissionGate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;

/**
 * Commits a checked import from the queue, as the person who uploaded it.
 *
 * The rows were validated in the import wizard and are held in a file (not in the job, so a large import does not fill the
 * queue); the job reads them, decides again whether the person may import into this table now, and commits them through the
 * same processor the wizard uses, so the batch, its history and its reversal are the same.
 */
final class RunQueuedImport implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    /** @param  array<string, mixed>  $context  a QueuedContext, as an array */
    public function __construct(
        public readonly string $definitionClass,
        public readonly string $disk,
        public readonly string $path,
        public readonly string $filename,
        public readonly bool $skipDuplicates,
        public readonly array $context,
        public readonly string $progressKey,
    ) {}

    public function handle(QueueManager $manager, ImportProcessor $processor): void
    {
        $asked = null;
        $label = __('architect::architect.import_progress_label', ['file' => $this->filename]);

        try {
            $manager->run(QueuedContext::fromArray($this->context), function (?Authenticatable $user) use (&$asked, $label, $processor): void {
                $asked = $user;
                $this->work($user, $label, $processor);
            });
        } catch (AuthorizationException|QueuedWorkException|UserNotFound $e) {
            QueueProgress::report($this->progressKey, $asked, fn ($p) => $p->label($label)->fail($e->getMessage()));
        } catch (\Throwable $e) {
            QueueProgress::report($this->progressKey, $asked, fn ($p) => $p->label($label)->fail(__('architect::architect.import_progress_failure', ['reason' => $e->getMessage()])));

            throw $e;
        } finally {
            Storage::disk($this->disk)->delete($this->path);
        }
    }

    private function work(?Authenticatable $user, string $label, ImportProcessor $processor): void
    {
        $class = $this->definitionClass;

        if (! class_exists($class) || ! is_subclass_of($class, ProvidesTableDefinition::class)) {
            throw new QueuedWorkException(__('architect::architect.import_queue_table_missing'));
        }

        $definition = $class::definition();
        $importDef = $definition->importDefinition;
        $userId = (int) $user?->getAuthIdentifier();

        if ($importDef === null || $user === null || $userId <= 0) {
            throw new QueuedWorkException(__('architect::architect.import_queue_import_unavailable'));
        }

        if (! app(PermissionResolver::class)->can($user, $importDef->permission)) {
            throw new AuthorizationException(__('architect::architect.import_queue_permission_lost'));
        }

        app(PermissionGate::class)->assertGoverned($user, $definition, 'import');

        $payload = json_decode((string) Storage::disk($this->disk)->get($this->path), true);

        if (! is_array($payload)) {
            throw new QueuedWorkException(__('architect::architect.import_queue_rows_unavailable'));
        }

        $keyed = [];

        foreach ($definition->columns as $column) {
            $keyed[$column->getKey()] = $column;
        }

        $batch = $processor->commit(
            definition: $definition,
            rows: array_values($payload),
            importColumns: $importDef->getImportColumns($keyed),
            filename: $this->filename,
            userId: $userId,
            skipDuplicates: $this->skipDuplicates,
            definitionClass: $this->definitionClass,
            onProgress: fn (int $done, int $total) => QueueProgress::report($this->progressKey, $user, fn ($p) => $p->label($label)->update($done, $total)),
        );

        QueueProgress::report($this->progressKey, $user, fn ($p) => $p->label($label)->complete(
            $batch->failed_rows > 0
                ? __('architect::architect.import_progress_partial', ['imported' => $batch->imported_rows, 'failed' => $batch->failed_rows])
                : __('architect::architect.import_progress_success', ['imported' => $batch->imported_rows]),
        ));
    }
}
