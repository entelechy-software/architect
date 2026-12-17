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
            if (! self::isPublic($address)) {
                throw new WebhookException("The webhook host '{$host}' leads to a private or reserved address, which is not allowed.");
            }
        }

        return ['host' => $host, 'port' => $port, 'ip' => $addresses[0]];
    }

    /**
     * Ranges PHP's private and reserved filters let through but that still lead inside a network: shared address space
     * (carrier-grade NAT, also used for internal addresses on some clouds), IETF protocol assignments, benchmarking,
     * documentation, deprecated IPv6 site-local, and IPv6 prefixes that carry an IPv4 address (NAT64, 6to4).
     */
    private const SPECIAL_RANGES = [
        '100.64.0.0/10',
        '192.0.0.0/24',
        '192.0.2.0/24',
        '198.18.0.0/15',
        '198.51.100.0/24',
        '203.0.113.0/24',
        '64:ff9b::/96',
        '64:ff9b:1::/48',
        '2002::/16',
        'fec0::/10',
    ];

    private static function isPublic(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        foreach (self::SPECIAL_RANGES as $range) {
            if (self::inRange($address, $range)) {
                return false;
            }
        }

        return true;
    }

    private static function inRange(string $address, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr);
        $ip = inet_pton($address);
        $net = inet_pton($subnet);

        if ($ip === false || $net === false || strlen($ip) !== strlen($net)) {
            return false;
        }

        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);

        if (strncmp($ip, $net, $bytes) !== 0) {
            return false;
        }

        $remainder = $bits % 8;

        if ($remainder === 0) {
            return true;
        }

        $mask = 0xFF << (8 - $remainder) & 0xFF;

        return (ord($ip[$bytes]) & $mask) === (ord($net[$bytes]) & $mask);
    }

    private static function allowsHttp(): bool
    {
        $environments = config('architect.webhooks.http_environments', ['local', 'testing']);

        return config('architect.webhooks.allow_http', false) === true || app()->environment(is_array($environments) ? $environments : []);
    }
}
