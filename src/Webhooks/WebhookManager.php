<?php

declare(strict_types=1);

namespace Entelechy\Architect\Webhooks;

use Entelechy\Architect\Access\Governance\GovernanceRegistry;
use Entelechy\Architect\Queues\QueueManager;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Illuminate\Support\Str;

/**
 * Architect's outbound webhooks: who is sent what, and the sending.
 *
 * Endpoints come from `config('architect.webhooks.endpoints')`, from `define()`, and from tables that call `->webhook()`.
 * An event is sent to every endpoint that wants it: a row is written for each (the delivery log), and a queued job posts the
 * payload, signed, retrying with backoff when the receiver is down or busy.
 */
final class WebhookManager
{
    /** @var array<string, WebhookEndpoint> */
    private array $defined = [];

    /** @var array<string, WebhookEndpoint>|null */
    private ?array $resolved = null;

    /** @param  WebhookEndpoint|array<string, mixed>  $endpoint */
    public function define(string $name, WebhookEndpoint|array $endpoint): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9 _.:-]{0,79}$/D', $name) !== 1) {
            throw new WebhookException("Webhook endpoint name '{$name}' is not valid: letters, digits, spaces and - _ . : (up to 80 characters).");
        }

        $this->defined[$name] = $endpoint instanceof WebhookEndpoint ? $endpoint : WebhookEndpoint::fromConfig($name, $endpoint);
        $this->resolved = null;
    }

    public function refresh(): void
    {
        $this->resolved = null;
    }

    /** @return array<string, WebhookEndpoint> */
    public function all(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $endpoints = [];
        $config = config('architect.webhooks.endpoints', []);

        foreach (is_array($config) ? $config : [] as $name => $entry) {
            if (is_string($name) && preg_match('/^[A-Za-z0-9][A-Za-z0-9 _.:-]{0,79}$/D', $name) === 1 && is_array($entry)) {
                $endpoints[$name] = WebhookEndpoint::fromConfig($name, $entry);
            }
        }

        return $this->resolved = [...$endpoints, ...$this->defined];
    }

    /** @return list<string> */
    public function problems(): array
    {
        $config = config('architect.webhooks.endpoints', []);
        $problems = [];

        if (! is_array($config)) {
            return ['architect.webhooks.endpoints must be an array of named endpoints.'];
        }

        foreach ($config as $name => $entry) {
            if (! is_string($name) || preg_match('/^[A-Za-z0-9][A-Za-z0-9 _.:-]{0,79}$/D', $name) !== 1) {
                $problems[] = 'architect.webhooks.endpoints has an entry whose name is not valid and is ignored.';
            } elseif (! is_array($entry)) {
                $problems[] = "architect.webhooks.endpoints.{$name} must be an array and is ignored.";
            }
        }

        foreach ($this->all() as $endpoint) {
            array_push($problems, ...$endpoint->problems);

            if ($endpoint->url !== '') {
                try {
                    UrlGuard::check($endpoint->url);
                } catch (WebhookException $e) {
                    $problems[] = "Webhook endpoint '{$endpoint->name}': ".$e->getMessage();
                }
            }
        }

        return $problems;
    }

    /** The endpoint a delivery was for, found again from its key: a name, or `table:Class:index`. */
    public function find(string $key): ?WebhookEndpoint
    {
        if (str_starts_with($key, 'table:')) {
            [, $class, $index] = array_pad(explode(':', $key, 3), 3, '');
            $class = str_replace('/', '\\', $class);

            if (! class_exists($class) || ! is_subclass_of($class, ProvidesTableDefinition::class) || ! ctype_digit($index)) {
                return null;
            }

            $definition = $class::definition();

            return $this->tableEndpoints($definition, $class, GovernanceRegistry::resourceFor($definition))[(int) $index] ?? null;
        }

        return $this->all()[$key] ?? null;
    }

    /**
     * The endpoints that want an event on a table: those the table declares, and any named in config or code.
     *
     * @return array<string, WebhookEndpoint> keyed by endpoint key
     */
    public function forTable(ArchitectTableDefinition $definition, string $definitionClass, string $resource, string $type): array
    {
        $event = $resource.'.'.$type;
        $wanted = [];

        foreach ($this->tableEndpoints($definition, $definitionClass, $resource) as $endpoint) {
            if ($endpoint->wants($event)) {
                $wanted[$endpoint->key] = $endpoint;
            }
        }

        foreach ($this->all() as $endpoint) {
            if ($endpoint->wants($event)) {
                $wanted[$endpoint->key] = $endpoint;
            }
        }

        return $wanted;
    }

    /** @return list<WebhookEndpoint> */
    public function tableEndpoints(ArchitectTableDefinition $definition, string $definitionClass, string $resource): array
    {
        $endpoints = [];

        foreach ($definition->webhooks as $index => $hook) {
            $endpoints[] = new WebhookEndpoint(
                key: 'table:'.str_replace('\\', '/', $definitionClass).':'.$index,
                name: $hook->name ?? $resource.' webhook',
                url: $hook->url,
                events: $hook->events,
                secrets: $hook->secrets,
                headers: $hook->headers,
                enabled: true,
                only: $hook->only,
                except: $hook->except,
                resource: $resource,
            );
        }

        return $endpoints;
    }

    /**
     * Sends an event of your own to every endpoint that wants it (or to one, by name).
     *
     *   Architect::webhooks()->dispatch('invoice.paid', ['invoice' => 42]);
     *
     * @param  array<string, mixed>  $data
     * @return list<WebhookDelivery>
     */
    public function dispatch(string $event, array $data = [], ?string $endpoint = null): array
    {
        if (preg_match('/^[A-Za-z0-9_.:-]{1,120}$/D', $event) !== 1) {
            throw new WebhookException("Webhook event '{$event}' is not valid: letters, digits and _ . : -.");
        }

        $targets = array_filter($this->all(), fn (WebhookEndpoint $e): bool => $endpoint !== null ? $e->name === $endpoint && $e->enabled : $e->wants($event));

        return $this->send($event, $data, $targets);
    }

    /**
     * Writes a delivery for each endpoint and queues the job that sends it.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, WebhookEndpoint>  $endpoints
     * @return list<WebhookDelivery>
     */
    public function send(string $event, array $data, array $endpoints): array
    {
        $deliveries = [];

        foreach ($endpoints as $endpoint) {
            $uuid = (string) Str::uuid();
            $delivery = WebhookDelivery::query()->create([
                'uuid' => $uuid,
                'endpoint_key' => $endpoint->key,
                'endpoint_name' => $endpoint->name,
                'host' => $endpoint->host(),
                'event' => $event,
                'payload' => ['id' => $uuid, 'event' => $event, 'created_at' => now()->toIso8601String(), 'data' => $endpoint->shape($data)],
                'status' => WebhookDelivery::PENDING,
            ]);

            $this->queue($delivery);
            $deliveries[] = $delivery;
        }

        return $deliveries;
    }

    /** Puts a delivery back in the queue to be tried again from the start (same delivery id, so a receiver can de-duplicate). */
    public function redeliver(WebhookDelivery $delivery): WebhookDelivery
    {
        $delivery->forceFill(['status' => WebhookDelivery::PENDING, 'attempts' => 0, 'error' => null, 'next_retry_at' => null])->save();
        $this->queue($delivery);

        return $delivery;
    }

    /** Whether a signature on a received webhook is genuine. For the receiving side. */
    /** @param  string|list<string>  $secrets */
    public function verify(string $body, ?string $signature, string|array $secrets, ?int $tolerance = null): bool
    {
        return WebhookSigner::verify($body, $signature, $secrets, $tolerance);
    }

    private function queue(WebhookDelivery $delivery): void
    {
        $job = new DeliverWebhook($delivery->id);
        app(QueueManager::class)->route($job);
        dispatch($job);
    }
}
