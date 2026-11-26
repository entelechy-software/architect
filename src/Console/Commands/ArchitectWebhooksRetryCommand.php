<?php

declare(strict_types=1);

namespace Entelechy\Architect\Console\Commands;

use Entelechy\Architect\Webhooks\WebhookDelivery;
use Entelechy\Architect\Webhooks\WebhookManager;
use Illuminate\Console\Command;

/** Sends webhooks again: one delivery by id, or every one that failed. */
final class ArchitectWebhooksRetryCommand extends Command
{
    protected $signature = 'architect:webhooks:retry {delivery? : The delivery id} {--failed : Retry every failed delivery}';

    protected $description = 'Send a webhook delivery again (or every failed one)';

    public function handle(WebhookManager $webhooks): int
    {
        $id = $this->argument('delivery');

        if ($id === null && ! $this->option('failed')) {
            $this->error('Give a delivery id, or --failed.');

            return self::INVALID;
        }

        $query = WebhookDelivery::query();
        $id !== null ? $query->whereKey((int) $id) : $query->where('status', WebhookDelivery::FAILED);
        $count = 0;

        $query->each(function (WebhookDelivery $delivery) use ($webhooks, &$count): void {
            $webhooks->redeliver($delivery);
            $count++;
        });

        $this->info($count === 1 ? '1 delivery queued to be sent again.' : "{$count} deliveries queued to be sent again.");

        return $count === 0 && $id !== null ? self::FAILURE : self::SUCCESS;
    }
}
