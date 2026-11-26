<?php

declare(strict_types=1);

namespace Entelechy\Architect\Webhooks;

use Entelechy\Architect\Webhooks\Events\WebhookDelivered;
use Entelechy\Architect\Webhooks\Events\WebhookFailed;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;

/**
 * Posts one webhook, signed, and records how it went.
 *
 * A receiver that is down, slow, rate-limiting or erroring (connection failures, 5xx, 408, 425, 429) is tried again after
 * each interval of `architect.webhooks.backoff`. Anything else that is not a 2xx (a 404, a 401, a redirect, a URL that is
 * not allowed) will not get better by waiting, and fails at once. The secret and the URL are looked up from the endpoint when
 * this runs, so neither is ever stored with the job or the delivery.
 */
final class DeliverWebhook implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries;

    public int $timeout;

    public function __construct(public readonly int $deliveryId)
    {
        $this->tries = count(self::backoffSeconds()) + 1;
        $this->timeout = (int) config('architect.webhooks.timeout', 10) + 10;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return self::backoffSeconds();
    }

    public function handle(WebhookManager $webhooks): void
    {
        $delivery = WebhookDelivery::query()->find($this->deliveryId);

        if ($delivery === null || $delivery->status === WebhookDelivery::DELIVERED) {
            return;
        }

        $endpoint = $webhooks->find($delivery->endpoint_key);

        if ($endpoint === null || ! $endpoint->enabled || $endpoint->url === '') {
            $this->giveUp($delivery, 'The endpoint no longer exists or is switched off.');

            return;
        }

        try {
            $target = UrlGuard::check($endpoint->url);
        } catch (WebhookException $e) {
            $this->giveUp($delivery, $e->getMessage());

            return;
        }

        $body = (string) json_encode($delivery->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $delivery->forceFill(['attempts' => max(1, $this->attempts()), 'last_attempt_at' => now()])->save();

        try {
            $response = $this->post($endpoint, $delivery, $body, $target);
        } catch (ConnectionException $e) {
            $this->retryOrGiveUp($delivery, 'The receiver could not be reached: '.$e->getMessage(), null);

            return;
        }

        $delivery->forceFill([
            'response_status' => $response->status(),
            'response_excerpt' => mb_substr(trim((string) $response->body()), 0, 500) ?: null,
        ]);

        if ($response->successful()) {
            $delivery->forceFill(['status' => WebhookDelivery::DELIVERED, 'delivered_at' => now(), 'next_retry_at' => null, 'error' => null])->save();
            event(new WebhookDelivered($delivery));

            return;
        }

        if ($this->retryable($response->status())) {
            $this->retryOrGiveUp($delivery, 'The receiver answered '.$response->status().'.', $response);

            return;
        }

        $this->giveUp($delivery, $response->redirect() ? 'The receiver redirected, and redirects are not followed.' : 'The receiver answered '.$response->status().', which will not change by trying again.');
    }

    /** Called by the queue when the job fails without having recorded an outcome (a crash, a timeout). */
    public function failed(\Throwable $e): void
    {
        $delivery = WebhookDelivery::query()->find($this->deliveryId);

        if ($delivery !== null && $delivery->status === WebhookDelivery::PENDING) {
            $this->giveUp($delivery, 'The job stopped: '.$e->getMessage());
        }
    }

    /**
     * @param  array{host: string, port: int, ip: ?string}  $target
     */
    private function post(WebhookEndpoint $endpoint, WebhookDelivery $delivery, string $body, array $target): Response
    {
        $options = ['allow_redirects' => false];

        if ($target['ip'] !== null && defined('CURLOPT_RESOLVE')) {
            // Connect to the address that was checked, whatever the name resolves to now.
            $options['curl'] = [CURLOPT_RESOLVE => ["{$target['host']}:{$target['port']}:{$target['ip']}"]];
        }

        $timestamp = time();

        return Http::timeout((int) config('architect.webhooks.timeout', 10))
            ->withOptions($options)
            ->withHeaders([
                ...$endpoint->headers,
                'User-Agent' => 'Architect-Webhooks/1',
                'X-Architect-Event' => $delivery->event,
                'X-Architect-Delivery' => $delivery->uuid,
                'X-Architect-Timestamp' => (string) $timestamp,
                'X-Architect-Signature' => WebhookSigner::header($body, $endpoint->secrets, $timestamp),
            ])
            ->withBody($body, 'application/json')
            ->post($endpoint->url);
    }

    private function retryable(int $status): bool
    {
        return $status >= 500 || in_array($status, [408, 425, 429], true);
    }

    private function retryOrGiveUp(WebhookDelivery $delivery, string $error, ?Response $response): void
    {
        $backoff = self::backoffSeconds();
        $attempt = max(1, $this->attempts());

        if ($attempt > count($backoff)) {
            $this->giveUp($delivery, $error.' It was tried '.$attempt.' times.');

            return;
        }

        $wait = $backoff[$attempt - 1];
        $retryAfter = $response?->header('Retry-After');

        if (is_string($retryAfter) && ctype_digit($retryAfter)) {
            $wait = min(max($wait, (int) $retryAfter), 86400);
        }

        $delivery->forceFill(['status' => WebhookDelivery::PENDING, 'error' => $error, 'next_retry_at' => now()->addSeconds($wait)])->save();
        $this->release($wait);
    }

    private function giveUp(WebhookDelivery $delivery, string $error): void
    {
        $delivery->forceFill(['status' => WebhookDelivery::FAILED, 'error' => $error, 'next_retry_at' => null])->save();
        event(new WebhookFailed($delivery));
        $this->delete();
    }

    /** @return list<int> */
    private static function backoffSeconds(): array
    {
        $backoff = config('architect.webhooks.backoff', [10, 60, 300, 900, 3600]);

        return array_values(array_map('intval', is_array($backoff) ? $backoff : []));
    }
}
