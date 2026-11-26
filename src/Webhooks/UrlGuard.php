<?php

declare(strict_types=1);

namespace Entelechy\Architect\Webhooks;

/**
 * Decides whether a webhook may be sent to a URL.
 *
 * A webhook sends your data to a URL somebody configured, from your server: so the URL must be http(s) (https, outside local
 * development (`architect.webhooks.http_environments`), unless you allow plain http), carry no credentials, and not lead to a machine on your own network (loopback,
 * private, link-local or reserved addresses) unless you allow that. The host is resolved here and the connection is then
 * pinned to the address that was checked, so a name that answers differently a moment later cannot send it elsewhere.
 */
final class UrlGuard
{
    /**
     * @return array{host: string, port: int, ip: ?string} the host, port and the address to connect to (null when not pinned)
     *
     * @throws WebhookException when the URL may not be used
     */
    public static function check(string $url): array
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            throw new WebhookException('The webhook URL is not a valid URL.');
        }

        $scheme = strtolower($parts['scheme']);

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new WebhookException('A webhook URL must be http or https.');
        }

        if ($scheme === 'http' && ! self::allowsHttp()) {
            throw new WebhookException('A webhook URL must be https. (Plain http is allowed in local development, or with architect.webhooks.allow_http.)');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new WebhookException('A webhook URL cannot contain a username or password: use a header.');
        }

        $host = trim($parts['host'], '[]');
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        if (config('architect.webhooks.allow_private_hosts', false) === true) {
            return ['host' => $host, 'port' => $port, 'ip' => null];
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : (gethostbynamel($host) ?: []);

        if ($addresses === []) {
            throw new WebhookException("The webhook host '{$host}' could not be resolved.");
        }

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new WebhookException("The webhook host '{$host}' leads to a private or reserved address, which is not allowed.");
            }
        }

        return ['host' => $host, 'port' => $port, 'ip' => $addresses[0]];
    }

    private static function allowsHttp(): bool
    {
        $environments = config('architect.webhooks.http_environments', ['local', 'testing']);

        return config('architect.webhooks.allow_http', false) === true || app()->environment(is_array($environments) ? $environments : []);
    }
}
