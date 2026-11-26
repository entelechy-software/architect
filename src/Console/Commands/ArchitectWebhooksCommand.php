<?php

declare(strict_types=1);

namespace Entelechy\Architect\Console\Commands;

use Entelechy\Architect\Webhooks\WebhookDelivery;
use Entelechy\Architect\Webhooks\WebhookManager;
use Illuminate\Console\Command;

/** Lists the endpoints Architect knows about and how their deliveries are going. */
final class ArchitectWebhooksCommand extends Command
{
    protected $signature = 'architect:webhooks:list';

    protected $description = 'List the webhook endpoints in config and code, with their recent delivery results';

    public function handle(WebhookManager $webhooks): int
    {
        $rows = [];

        foreach ($webhooks->all() as $endpoint) {
            $counts = WebhookDelivery::query()->where('endpoint_key', $endpoint->key)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            $rows[] = [$endpoint->name, $endpoint->host(), implode(', ', $endpoint->events), $endpoint->enabled ? 'on' : 'off', (int) ($counts['delivered'] ?? 0), (int) ($counts['pending'] ?? 0), (int) ($counts['failed'] ?? 0)];
        }

        if ($rows === []) {
            $this->line('No endpoints are defined in config or code. (Tables that call ->webhook() declare their own.)');

            return self::SUCCESS;
        }

        $this->table(['Endpoint', 'Host', 'Events', 'State', 'Delivered', 'Waiting', 'Failed'], $rows);

        return self::SUCCESS;
    }
}
