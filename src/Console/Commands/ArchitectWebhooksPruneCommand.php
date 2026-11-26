<?php

declare(strict_types=1);

namespace Entelechy\Architect\Console\Commands;

use Entelechy\Architect\Webhooks\WebhookDelivery;
use Illuminate\Console\Command;

/** Deletes old deliveries (and their payloads). Waiting deliveries are kept. Run daily (Architect schedules it). */
final class ArchitectWebhooksPruneCommand extends Command
{
    protected $signature = 'architect:webhooks:prune {--days= : Keep this many days (default: architect.webhooks.keep_days)}';

    protected $description = 'Delete webhook deliveries older than the retention period';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('architect.webhooks.keep_days', 30));

        if ($days < 1) {
            $this->error('Keep at least one day.');

            return self::INVALID;
        }

        $count = WebhookDelivery::query()->where('status', '!=', WebhookDelivery::PENDING)->where('created_at', '<', now()->subDays($days))->delete();
        $this->info($count === 1 ? '1 old delivery removed.' : "{$count} old deliveries removed.");

        return self::SUCCESS;
    }
}
