<?php

declare(strict_types=1);

namespace Entelechy\Architect\Webhooks;

/**
 * Signs a webhook so the receiver can tell it came from you, and has not been changed or replayed.
 *
 * The header is `t=<unix time>,v1=<hex>`: the HMAC-SHA256 of `"<time>.<body>"` with the secret. Signing with several secrets
 * (while one is being rotated out) adds a `v1=` for each, and the receiver accepts any it knows. The timestamp is inside the
 * signed text, so an old request cannot be replayed with a new time.
 *
 * To verify in a receiving Laravel application:
 *
 *   WebhookSigner::verify($request->getContent(), $request->header('X-Architect-Signature'), config('services.orders.secret'));
 */
final class WebhookSigner
{
    /** @param  list<string>  $secrets */
    public static function header(string $body, array $secrets, ?int $timestamp = null): string
    {
        $timestamp ??= time();
        $parts = ['t='.$timestamp];

        foreach ($secrets as $secret) {
            $parts[] = 'v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
        }

        return implode(',', $parts);
    }

    /**
     * @param  string|list<string>  $secrets  every secret the receiver will accept
     * @param  int|null  $tolerance  seconds the signature's time may differ from now (default: architect.webhooks.tolerance); 0 skips the check
     */
    public static function verify(string $body, ?string $header, string|array $secrets, ?int $tolerance = null, ?int $now = null): bool
    {
        if ($header === null || $header === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === []) {
            return false;
        }

        $tolerance ??= (int) config('architect.webhooks.tolerance', 300);

        if ($tolerance > 0 && abs(($now ?? time()) - $timestamp) > $tolerance) {
            return false;
        }

        foreach ((array) $secrets as $secret) {
            $expected = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

            foreach ($signatures as $signature) {
                if (hash_equals($expected, $signature)) {
                    return true;
                }
            }
        }

        return false;
    }
}
