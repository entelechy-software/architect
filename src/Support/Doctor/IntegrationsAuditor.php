<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Doctor;

use Entelechy\Architect\Webhooks\WebhookManager;
use Illuminate\Support\Facades\Schema;

/** Reports queue and webhook settings that would not work or would surprise: bad endpoints, a missing table, work that will not be queued at all. */
final class IntegrationsAuditor
{
    /** @return list<string> */
    public function findings(): array
    {
        $webhooks = app(WebhookManager::class);
        $webhooks->refresh();
        $problems = $webhooks->problems();

        $connection = config('architect.integrations.connection');
        $schema = Schema::connection(is_string($connection) && $connection !== '' ? $connection : null);

        try {
            foreach (['architect_queued_exports' => 'queued exports', 'architect_webhook_deliveries' => 'webhooks'] as $table => $what) {
                if (! $schema->hasTable($table)) {
                    $problems[] = "The {$table} table does not exist, so {$what} cannot be used: run the package migrations.";
                }
            }
        } catch (\Throwable $e) {
            $problems[] = 'The integrations connection could not be checked: '.$e->getMessage();
        }

        $queue = config('architect.queues.connection') ?? config('queue.default');

        if ($queue === 'sync') {
            $problems[] = "The queue connection is 'sync', so queued exports, bulk actions, imports and webhooks run inside the request (a slow webhook receiver holds the user up). Set architect.queues.connection, or a real default queue.";
        }

        $disk = config('architect.queues.exports.disk', 'local');

        if (! is_string($disk) || config("filesystems.disks.{$disk}") === null) {
            $problems[] = "architect.queues.exports.disk names a disk ('".(is_string($disk) ? $disk : '?')."') that is not in config/filesystems.php.";
        }

        $backoff = config('architect.webhooks.backoff');

        if (! is_array($backoff) || $backoff === [] || array_filter($backoff, fn ($s): bool => ! is_int($s) || $s < 1) !== []) {
            $problems[] = 'architect.webhooks.backoff must be a list of seconds (whole numbers of at least 1), one for each retry.';
        }

        return $problems;
    }
}
