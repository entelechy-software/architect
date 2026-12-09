<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues;

use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Permissions\PermissionGate;
use Entelechy\Architect\Webhooks\RecordWebhooks;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Runs one bulk action on many records, in chunks, as the person who chose it.
 *
 * The job carries the table, the action's key and the ids; it finds the action again on the table's definition, so it works
 * for any bulk action, including your own. Before each record is touched the person's rights are decided again: a record they
 * may no longer act on is skipped, and the message says how many were.
 */
final class RunQueuedBulkAction implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    /**
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $context  a QueuedContext, as an array
     */
    public function __construct(
        public readonly string $definitionClass,
        public readonly string $key,
        public readonly array $ids,
        public readonly ?string $reason,
        public readonly array $context,
        public readonly string $progressKey,
        public readonly int $chunk = 100,
    ) {}

    public function handle(QueueManager $manager): void
    {
        $asked = null;
        $label = $this->key;

        try {
            $manager->run(QueuedContext::fromArray($this->context), function (?Authenticatable $user) use (&$asked, &$label): void {
                $asked = $user;
                $label = $this->work($user);
            });
        } catch (AuthorizationException|QueuedWorkException|UserNotFound $e) {
            // Expected: they may no longer do this, or are gone. Nothing to retry.
            QueueProgress::report($this->progressKey, $asked, fn ($p) => $p->label($label)->fail($e->getMessage()));
        } catch (\Throwable $e) {
            QueueProgress::report($this->progressKey, $asked, fn ($p) => $p->label($label)->fail(__('architect::architect.queued_bulk_failed')));

            throw $e;
        }
    }

    /** @return string the label shown with the progress */
    private function work(?Authenticatable $user): string
    {
        $class = $this->definitionClass;

        if (! class_exists($class) || ! is_subclass_of($class, ProvidesTableDefinition::class)) {
            throw new QueuedWorkException(__('architect::architect.queued_bulk_table_missing'));
        }

        $definition = $class::definition();
        $action = null;

        foreach ($definition->bulkActions as $candidate) {
            if ($candidate->getKey() === $this->key) {
                $action = $candidate;
                break;
            }
        }

        if ($action === null) {
            throw new QueuedWorkException(__('architect::architect.queued_bulk_action_missing', ['action' => $this->key]));
        }

        $label = __('architect::architect.queued_bulk_label', [
            'action' => $action->getLabel(),
            'table' => $definition->title ?? __('architect::architect.queued_bulk_records'),
        ]);
        $gate = app(PermissionGate::class);
        $dataModel = app($definition->dataModelClass);

        if (! $gate->userCan($user, $action->permissionNode() ?? $gate->bulkNode($definition, $this->key))) {
            throw new AuthorizationException(__('architect::architect.queued_bulk_permission_lost'));
        }

        $ids = $this->ids;
        $skipped = 0;

        if (in_array($this->key, ['archive', 'delete', 'restore'], true)) {
            $ids = [];

            foreach ($this->ids as $id) {
                try {
                    $gate->assertCanActOnRecord($user, $definition, $dataModel, 'remove', $id, $this->key === 'restore' ? 'restore' : null, $this->key);
                    $ids[] = $id;
                } catch (AuthorizationException) {
                    $skipped++;
                }
            }
        } else {
            $gate->assertGoverned($user, $definition, $this->key);
        }

        $total = count($ids);
        $done = 0;
        QueueProgress::report($this->progressKey, $user, fn ($p) => $p->label($label)->update(0, max($total, 1)));

        $webhooks = app(RecordWebhooks::class);
        $type = RecordWebhooks::eventForBulk($this->key);

        foreach (array_chunk($ids, max(1, $this->chunk)) as $part) {
            $snapshots = [];

            if ($type !== null && $type !== 'restored') {
                foreach ($part as $id) {
                    $snapshots[$id] = $webhooks->snapshot($definition, $this->definitionClass, $dataModel, $type, $id);
                }
            }

            $result = $action->handle($part, $dataModel, $this->reason);

            if (! $result['success']) {
                throw new QueuedWorkException($result['message']);
            }

            if ($type !== null) {
                foreach ($part as $id) {
                    $webhooks->record($definition, $this->definitionClass, $dataModel, $type, $id, $user, [], $snapshots[$id] ?? null);
                }
            }

            $done += count($part);
            QueueProgress::report($this->progressKey, $user, fn ($p) => $p->label($label)->update($done, max($total, 1)));
        }

        $message = $skipped > 0
            ? __('architect::architect.queued_bulk_done_with_skips', ['done' => $done, 'total' => count($this->ids), 'skipped' => $skipped])
            : __('architect::architect.queued_bulk_done', ['done' => $done, 'total' => count($this->ids)]);
        QueueProgress::report($this->progressKey, $user, fn ($p) => $p->label($label)->complete($message));

        return $label;
    }
}
