<?php

declare(strict_types=1);

namespace Entelechy\Architect\Webhooks;

use Entelechy\Architect\Access\Roles\Role;

/**
 * A place webhooks are sent to, and what it wants.
 *
 * `events` are patterns over `resource.event` (`orders.created`, `orders.*`, `*.deleted`). An endpoint a table declares for
 * itself is scoped to that table: its events are just the event names (`created`) and it never sees another table's.
 * `only` / `except` trim the record in the payload to named columns.
 */
final class WebhookEndpoint
{
    /** Header names a custom header may not replace: Architect sets them. */
    private const RESERVED = ['content-type', 'user-agent', 'host', 'content-length', 'x-architect-event', 'x-architect-delivery', 'x-architect-timestamp', 'x-architect-signature'];

    /**
     * @param  list<string>  $events
     * @param  list<string>  $secrets  every secret to sign with (more than one while rotating)
     * @param  array<string, string>  $headers
     * @param  list<string>|null  $only
     * @param  list<string>|null  $except
     * @param  list<string>  $problems
     */
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly string $url,
        public readonly array $events,
        public readonly array $secrets,
        public readonly array $headers = [],
        public readonly bool $enabled = true,
        public readonly ?array $only = null,
        public readonly ?array $except = null,
        public readonly ?string $resource = null,
        public readonly array $problems = [],
    ) {}

    /** @param  array<string, mixed>  $config */
    public static function fromConfig(string $name, array $config): self
    {
        $problems = [];
        $url = is_string($config['url'] ?? null) ? trim($config['url']) : '';

        if ($url === '') {
            $problems[] = "Webhook endpoint '{$name}' has no url, so nothing is sent to it.";
        }

        $events = array_values(array_filter((array) ($config['events'] ?? []), fn ($e): bool => is_string($e) && preg_match('/^[A-Za-z0-9_.:*-]{1,120}$/D', $e) === 1));

        if ($events === []) {
            $problems[] = "Webhook endpoint '{$name}' names no events, so it receives nothing.";
        }

        $secrets = array_values(array_filter((array) ($config['secret'] ?? []), fn ($s): bool => is_string($s) && $s !== ''));

        if ($secrets === []) {
            $problems[] = "Webhook endpoint '{$name}' has no secret, so its payloads cannot be signed and the receiver cannot tell they are yours.";
        }

        return new self($name, $name, $url, $events, $secrets, self::headers(is_array($config['headers'] ?? null) ? $config['headers'] : [], $name, $problems), ($config['enabled'] ?? true) !== false, self::list($config['only'] ?? null), self::list($config['except'] ?? null), null, $problems);
    }

    /** Whether this endpoint wants an event, named `resource.type`. */
    public function wants(string $event): bool
    {
        if (! $this->enabled || $this->url === '') {
            return false;
        }

        foreach ($this->events as $pattern) {
            if ($this->resource !== null && ! str_contains($pattern, '.')) {
                $pattern = $this->resource.'.'.($pattern === '*' ? '*' : $pattern);
            }

            if (Role::matches($pattern, $event)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The event data this endpoint is sent: the record and its changes trimmed to the columns it asked for.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function shape(array $data): array
    {
        foreach (['record', 'changes'] as $part) {
            if (isset($data[$part]) && is_array($data[$part])) {
                $values = $this->only !== null ? array_intersect_key($data[$part], array_flip($this->only)) : $data[$part];
                $data[$part] = $this->except !== null ? array_diff_key($values, array_flip($this->except)) : $values;
            }
        }

        return $data;
    }

    public function host(): string
    {
        return (string) (parse_url($this->url, PHP_URL_HOST) ?: 'unknown');
    }

    /**
     * @param  array<int|string, mixed>  $headers
     * @param  list<string>  $problems
     * @return array<string, string>
     */
    public static function headers(array $headers, string $name, array &$problems): array
    {
        $clean = [];

        foreach ($headers as $header => $value) {
            if (! is_string($header) || preg_match('/^[A-Za-z0-9-]{1,60}$/D', $header) !== 1 || ! is_scalar($value) || preg_match('/[\r\n]/', (string) $value) === 1) {
                $problems[] = "Webhook endpoint '{$name}' has a header that is not a valid name and value, and it is ignored.";

                continue;
            }

            if (in_array(strtolower($header), self::RESERVED, true)) {
                $problems[] = "Webhook endpoint '{$name}': the header '{$header}' is set by Architect and your value is ignored.";

                continue;
            }

            $clean[$header] = (string) $value;
        }

        return $clean;
    }

    /** @return list<string>|null */
    private static function list(mixed $value): ?array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_string')) : null;
    }
}
