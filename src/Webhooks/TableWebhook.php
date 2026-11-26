<?php

declare(strict_types=1);

namespace Entelechy\Architect\Webhooks;

/** A webhook a table declares for itself with `->webhook()`. */
final class TableWebhook
{
    /**
     * @param  list<string>  $events  event names (`created`, `updated`, ...), not patterns over other resources
     * @param  list<string>  $secrets
     * @param  array<string, string>  $headers
     * @param  list<string>|null  $only
     * @param  list<string>|null  $except
     */
    public function __construct(
        public readonly string $url,
        public readonly array $events,
        public readonly array $secrets,
        public readonly array $headers,
        public readonly ?array $only,
        public readonly ?array $except,
        public readonly ?string $name,
    ) {}
}
