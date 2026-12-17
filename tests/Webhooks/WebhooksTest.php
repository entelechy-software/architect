<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Webhooks;

use Entelechy\Architect\Access\Approvals\ApprovalRequest;
use Entelechy\Architect\Access\Approvals\ApprovalService;
use Entelechy\Architect\Access\Roles\RolePermissionResolver;
use Entelechy\Architect\Architect;
use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Queues\QueueManager;
use Entelechy\Architect\Queues\RunQueuedBulkAction;
use Entelechy\Architect\Support\Doctor\IntegrationsAuditor;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Livewire\Engine;
use Entelechy\Architect\Table\Livewire\FormPanel;
use Entelechy\Architect\Tests\Access\AccessTestCase;
use Entelechy\Architect\Tests\Fixtures\Access\AccUser;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrder;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrderTable;
use Entelechy\Architect\Webhooks\DeliverWebhook;
use Entelechy\Architect\Webhooks\Events\WebhookDelivered;
use Entelechy\Architect\Webhooks\Events\WebhookFailed;
use Entelechy\Architect\Webhooks\Livewire\WebhookDeliveries;
use Entelechy\Architect\Webhooks\UrlGuard;
use Entelechy\Architect\Webhooks\WebhookDelivery;
use Entelechy\Architect\Webhooks\WebhookEndpoint;
use Entelechy\Architect\Webhooks\WebhookException;
use Entelechy\Architect\Webhooks\WebhookManager;
use Entelechy\Architect\Webhooks\WebhookSigner;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Queue\Jobs\FakeJob;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Livewire\Livewire;

final class WebhooksTest extends AccessTestCase
{
    private AccUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('gov_orders', function ($table): void {
            $table->id();
            $table->string('name');
            $table->integer('amount')->default(0);
            $table->string('secret_note')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        GovOrder::create(['name' => 'First', 'amount' => 10]);
        GovOrder::create(['name' => 'Second', 'amount' => 20]);

        config(['architect.webhooks.allow_private_hosts' => true]);
        $this->roles(['clerk' => ['permissions' => ['orders.*']], 'ops' => ['permissions' => ['orders.*', 'architect.webhooks.manage']]]);
        config(['architect.permissions.resolver' => RolePermissionResolver::class]);
        $this->app->forgetInstance(PermissionResolver::class);
        $this->user = $this->user(['name' => 'Clara', 'role' => 'clerk']);
        $this->actingAs($this->user);
        Queue::fake();
    }

    private function hooks(): WebhookManager
    {
        return app(WebhookManager::class);
    }

    private function deliveries(): Collection
    {
        return WebhookDelivery::query()->orderBy('id')->get();
    }

    private function send(WebhookDelivery $delivery, ?int $attempt = null): DeliverWebhook
    {
        $job = new DeliverWebhook($delivery->id);

        if ($attempt !== null) {
            $fake = new FakeJob;
            $fake->attempts = $attempt;
            $job->setJob($fake);
        }

        $job->handle($this->hooks());

        return $job;
    }

    private function endpoint(array $over = []): array
    {
        return $over + ['url' => 'https://receiver.test/hooks/orders?token=SECRET-IN-URL', 'events' => ['orders.*'], 'secret' => 's3cret', 'headers' => ['X-Tenant' => 'acme']];
    }

    // ---- signing ----------------------------------------------------------------------------------------------

    public function test_a_signature_verifies_with_the_secret_and_nothing_else(): void
    {
        $body = '{"event":"orders.created"}';
        $header = WebhookSigner::header($body, ['s3cret'], 1_700_000_000);

        $this->assertMatchesRegularExpression('/^t=1700000000,v1=[0-9a-f]{64}$/', $header);
        $this->assertTrue(WebhookSigner::verify($body, $header, 's3cret', 300, 1_700_000_100));
        $this->assertFalse(WebhookSigner::verify($body, $header, 'wrong', 300, 1_700_000_100));
        $this->assertFalse(WebhookSigner::verify($body.' ', $header, 's3cret', 300, 1_700_000_100), 'a changed body');
        $this->assertFalse(WebhookSigner::verify($body, str_replace('t=1700000000', 't=1700000050', $header), 's3cret', 300, 1_700_000_100), 'a changed time');
    }

    public function test_an_old_signature_is_a_replay(): void
    {
        $header = WebhookSigner::header('x', ['k'], 1_700_000_000);

        $this->assertFalse(WebhookSigner::verify('x', $header, 'k', 300, 1_700_000_000 + 301));
        $this->assertTrue(WebhookSigner::verify('x', $header, 'k', 300, 1_700_000_000 + 299));
        $this->assertTrue(WebhookSigner::verify('x', $header, 'k', 0, 1_800_000_000), 'a tolerance of 0 switches the check off');
        config(['architect.webhooks.tolerance' => 10]);
        $this->assertFalse(WebhookSigner::verify('x', $header, 'k', null, 1_700_000_100));
    }

    public function test_a_secret_can_be_rotated_with_two_in_force(): void
    {
        $header = WebhookSigner::header('x', ['new', 'old'], 1_700_000_000);

        $this->assertSame(2, substr_count($header, 'v1='));
        $this->assertTrue(WebhookSigner::verify('x', $header, 'old', 0));
        $this->assertTrue(WebhookSigner::verify('x', $header, 'new', 0));
        $this->assertTrue(WebhookSigner::verify('x', $header, ['gone', 'new'], 0));
        $this->assertFalse(WebhookSigner::verify('x', $header, 'neither', 0));
    }

    public function test_a_malformed_or_missing_header_is_not_genuine(): void
    {
        foreach ([null, '', 'garbage', 't=abc,v1=ff', 'v1=ff', 't=1700000000', 't=1700000000,v1='] as $header) {
            $this->assertFalse(WebhookSigner::verify('x', $header, 'k', 0), (string) $header);
        }

        $this->assertTrue($this->hooks()->verify('x', WebhookSigner::header('x', ['k']), 'k'));
    }

    // ---- where it may be sent ---------------------------------------------------------------------------------

    public function test_an_address_on_your_own_network_is_refused(): void
    {
        config(['architect.webhooks.allow_private_hosts' => false]);

        foreach (['http://127.0.0.1/x', 'http://10.0.0.5/x', 'http://192.168.1.1/x', 'http://169.254.169.254/latest/meta-data', 'http://[::1]/x', 'http://172.16.0.1/x', 'http://0.0.0.0/x'] as $url) {
            try {
                UrlGuard::check($url);
                $this->fail("{$url} should be refused");
            } catch (WebhookException $e) {
                $this->assertStringContainsString('private or reserved', $e->getMessage(), $url);
            }
        }

        $this->assertSame(['host' => '93.184.216.34', 'port' => 443, 'ip' => '93.184.216.34'], UrlGuard::check('https://93.184.216.34/hook'));
    }

    public function test_special_ranges_that_php_does_not_call_private_are_refused(): void
    {
        config(['architect.webhooks.allow_private_hosts' => false]);

        $refused = [
            'https://100.64.0.1/x', 'https://100.127.255.254/x', 'https://192.0.0.8/x', 'https://198.18.0.1/x',
            'https://192.0.2.1/x', 'https://[64:ff9b::a00:1]/x', 'https://[2002:a00:1::1]/x', 'https://[fec0::1]/x',
        ];

        foreach ($refused as $url) {
            try {
                UrlGuard::check($url);
                $this->fail("{$url} should be refused");
            } catch (WebhookException $e) {
                $this->assertStringContainsString('private or reserved', $e->getMessage(), $url);
            }
        }

        foreach (['https://100.63.255.255/x', 'https://100.128.0.1/x', 'https://198.20.0.1/x', 'https://[2606:4700::1111]/x'] as $url) {
            $this->assertNotNull(UrlGuard::check($url)['ip'], "{$url} is public and should be allowed");
        }
    }

    public function test_the_checks_on_the_url_itself(): void
    {
        config(['architect.webhooks.allow_private_hosts' => false]);

        foreach ([
            'ftp://93.184.216.34/x' => 'http or https',
            'not a url' => 'not a valid URL',
            'https://user:pass@93.184.216.34/x' => 'username or password',
            'https://nonexistent.invalid/x' => 'could not be resolved',
        ] as $url => $why) {
            try {
                UrlGuard::check($url);
                $this->fail("{$url} should be refused");
            } catch (WebhookException $e) {
                $this->assertStringContainsString($why, $e->getMessage(), $url);
            }
        }
    }

    public function test_plain_http_needs_to_be_allowed_outside_development(): void
    {
        config(['architect.webhooks.allow_private_hosts' => false]);
        $this->assertSame(80, UrlGuard::check('http://93.184.216.34:80/x')['port'], 'allowed while testing');

        config(['architect.webhooks.http_environments' => []]);
        try {
            UrlGuard::check('http://93.184.216.34/x');
            $this->fail('refused');
        } catch (WebhookException $e) {
            $this->assertStringContainsString('must be https', $e->getMessage());
        }

        config(['architect.webhooks.allow_http' => true]);
        $this->assertSame('93.184.216.34', UrlGuard::check('http://93.184.216.34/x')['host']);
    }

    public function test_private_hosts_can_be_allowed_and_are_then_not_pinned(): void
    {
        config(['architect.webhooks.allow_private_hosts' => true]);

        $this->assertSame(['host' => '127.0.0.1', 'port' => 8000, 'ip' => null], UrlGuard::check('http://127.0.0.1:8000/hook'));
    }

    // ---- endpoints --------------------------------------------------------------------------------------------

    public function test_an_endpoint_says_what_is_wrong_with_it(): void
    {
        $bare = WebhookEndpoint::fromConfig('bare', []);

        $this->assertCount(3, $bare->problems);
        $this->assertFalse($bare->wants('orders.created'));
        $this->assertSame([], WebhookEndpoint::fromConfig('ok', $this->endpoint())->problems);
    }

    public function test_events_are_patterns_and_a_table_scoped_endpoint_uses_bare_names(): void
    {
        $global = WebhookEndpoint::fromConfig('g', $this->endpoint(['events' => ['orders.created', '*.deleted', 'invoices.*']]));

        $this->assertTrue($global->wants('orders.created'));
        $this->assertTrue($global->wants('anything.deleted'));
        $this->assertTrue($global->wants('invoices.paid'));
        $this->assertFalse($global->wants('orders.updated'));

        $scoped = new WebhookEndpoint('t', 't', 'https://x.test', ['created', '*'], ['s'], resource: 'orders');
        $this->assertTrue($scoped->wants('orders.created'));
        $this->assertTrue($scoped->wants('orders.anything'), 'the bare * is every event of its table');
        $this->assertFalse($scoped->wants('invoices.created'), 'never another table');

        $off = WebhookEndpoint::fromConfig('o', $this->endpoint(['enabled' => false]));
        $this->assertFalse($off->wants('orders.created'));
    }

    public function test_custom_headers_are_kept_clean_and_cannot_replace_architects(): void
    {
        $endpoint = WebhookEndpoint::fromConfig('h', $this->endpoint(['headers' => ['X-Tenant' => 'acme', 'X-Architect-Signature' => 'forged', 'Content-Type' => 'text/plain', 'Bad Header' => 'x', 'X-Evil' => "a\r\nInjected: 1"]]));

        $this->assertSame(['X-Tenant' => 'acme'], $endpoint->headers);
        $this->assertCount(4, array_filter($endpoint->problems, fn ($p) => str_contains($p, 'header')));
    }

    public function test_an_endpoint_trims_the_record_it_sends(): void
    {
        $data = ['id' => 1, 'record' => ['id' => 1, 'name' => 'A', 'amount' => 5], 'changes' => ['name' => 'A', 'amount' => 5], 'actor' => ['id' => '1']];

        $only = WebhookEndpoint::fromConfig('o', $this->endpoint(['only' => ['id', 'name']]))->shape($data);
        $this->assertSame(['id' => 1, 'name' => 'A'], $only['record']);
        $this->assertSame(['name' => 'A'], $only['changes']);

        $except = WebhookEndpoint::fromConfig('e', $this->endpoint(['except' => ['amount']]))->shape($data);
        $this->assertSame(['id' => 1, 'name' => 'A'], $except['record']);
        $this->assertSame(['id' => '1'], $except['actor']);
    }

    // ---- the manager ------------------------------------------------------------------------------------------

    public function test_endpoints_come_from_config_and_code_and_code_wins(): void
    {
        config(['architect.webhooks.endpoints' => ['a' => $this->endpoint(), 'b' => $this->endpoint(), 'bad name!' => $this->endpoint(), 'c' => 'no']]);
        $this->hooks()->refresh();
        $this->assertSame(['a', 'b'], array_keys($this->hooks()->all()));

        $this->hooks()->define('a', $this->endpoint(['url' => 'https://other.test/x']));
        $this->assertSame('other.test', $this->hooks()->all()['a']->host());

        $this->expectException(WebhookException::class);
        $this->hooks()->define('no/slash', $this->endpoint());
    }

    public function test_the_manager_reports_config_it_would_ignore(): void
    {
        config(['architect.webhooks.endpoints' => ['plain' => $this->endpoint(['url' => 'ftp://x.test']), 'bad name!' => [], 'str' => 'no', 'nosecret' => $this->endpoint(['secret' => ''])]]);
        $this->hooks()->refresh();
        $found = implode("\n", $this->hooks()->problems());

        $this->assertStringContainsString("'plain': A webhook URL must be http or https", $found);
        $this->assertStringContainsString('name is not valid', $found);
        $this->assertStringContainsString('webhooks.endpoints.str must be an array', $found);
        $this->assertStringContainsString("'nosecret' has no secret", $found);
    }

    public function test_an_event_of_your_own_goes_to_the_endpoints_that_want_it(): void
    {
        $this->hooks()->define('billing', $this->endpoint(['events' => ['invoice.*']]));
        $this->hooks()->define('other', $this->endpoint(['events' => ['order.*']]));

        $sent = Architect::webhooks()->dispatch('invoice.paid', ['invoice' => 42]);

        $this->assertCount(1, $sent);
        $this->assertSame('billing', $sent[0]->endpoint_name);
        $this->assertSame('receiver.test', $sent[0]->host);
        $this->assertSame('invoice.paid', $sent[0]->payload['event']);
        $this->assertSame(['invoice' => 42], $sent[0]->payload['data']);
        $this->assertSame($sent[0]->uuid, $sent[0]->payload['id']);
        Queue::assertPushed(DeliverWebhook::class, 1);

        $this->assertCount(1, $this->hooks()->dispatch('anything', [], 'other'), 'a named endpoint gets it whatever its patterns');
    }

    public function test_an_event_name_is_checked(): void
    {
        $this->expectException(WebhookException::class);
        $this->hooks()->dispatch('bad name!', []);
    }

    public function test_the_delivery_never_stores_the_secret_or_the_url(): void
    {
        $this->hooks()->define('billing', $this->endpoint());
        $delivery = $this->hooks()->dispatch('orders.created', ['a' => 1])[0];
        $stored = json_encode(WebhookDelivery::query()->find($delivery->id)->getAttributes());
        $job = serialize(new DeliverWebhook($delivery->id));

        foreach ([$stored, $job] as $where) {
            $this->assertStringNotContainsString('s3cret', $where);
            $this->assertStringNotContainsString('SECRET-IN-URL', $where);
            $this->assertStringNotContainsString('/hooks/orders', $where);
            $this->assertStringNotContainsString('acme', $where);
        }
    }

    public function test_a_delivery_can_be_sent_again_with_the_same_id(): void
    {
        $this->hooks()->define('billing', $this->endpoint());
        $delivery = $this->hooks()->dispatch('orders.created')[0];
        $delivery->update(['status' => 'failed', 'attempts' => 6, 'error' => 'x']);

        $this->hooks()->redeliver($delivery);

        $fresh = $delivery->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertSame(0, $fresh->attempts);
        $this->assertNull($fresh->error);
        Queue::assertPushed(DeliverWebhook::class, 2);
    }

    // ---- sending ----------------------------------------------------------------------------------------------

    public function test_a_webhook_is_posted_signed_with_its_headers(): void
    {
        Event::fake([WebhookDelivered::class]);
        Http::fake(['receiver.test/*' => Http::response('ok', 200)]);
        $this->hooks()->define('billing', $this->endpoint());
        $delivery = $this->hooks()->dispatch('orders.created', ['id' => 5])[0];

        $this->send($delivery);

        Http::assertSent(function (Request $request) use ($delivery): bool {
            $body = $request->body();

            return $request->url() === 'https://receiver.test/hooks/orders?token=SECRET-IN-URL'
                && $request->method() === 'POST'
                && $request->hasHeader('Content-Type', 'application/json')
                && $request->header('X-Architect-Event') === ['orders.created']
                && $request->header('X-Architect-Delivery') === [$delivery->uuid]
                && $request->header('X-Tenant') === ['acme']
                && $request->header('User-Agent') === ['Architect-Webhooks/1']
                && WebhookSigner::verify($body, $request->header('X-Architect-Signature')[0], 's3cret')
                && (string) $request->header('X-Architect-Timestamp')[0] === (string) preg_replace('/^t=(\d+),.*/', '$1', $request->header('X-Architect-Signature')[0])
                && json_decode($body, true)['id'] === $delivery->uuid
                && json_decode($body, true)['data'] === ['id' => 5];
        });

        $fresh = $delivery->fresh();
        $this->assertSame('delivered', $fresh->status);
        $this->assertSame(200, $fresh->response_status);
        $this->assertSame('ok', $fresh->response_excerpt);
        $this->assertSame(1, $fresh->attempts);
        $this->assertNotNull($fresh->delivered_at);
        Event::assertDispatched(WebhookDelivered::class);
    }

    public function test_a_delivered_webhook_is_not_sent_twice(): void
    {
        Http::fake();
        $this->hooks()->define('billing', $this->endpoint());
        $delivery = $this->hooks()->dispatch('orders.created')[0];
        $delivery->update(['status' => 'delivered']);

        $this->send($delivery);
        (new DeliverWebhook(9999))->handle($this->hooks());

        Http::assertNothingSent();
    }

    public function test_an_answer_that_will_not_improve_fails_at_once(): void
    {
        Event::fake([WebhookFailed::class]);
        $this->hooks()->define('billing', $this->endpoint());

        Http::fake(['*' => Http::sequence()->push('nope', 404)->push('nope', 401)->push('nope', 400)]);

        foreach ([404 => 'will not change by trying again', 401 => '401', 400 => '400'] as $status => $why) {
            $delivery = $this->hooks()->dispatch('orders.created')[0];
            $this->send($delivery);

            $fresh = $delivery->fresh();
            $this->assertSame('failed', $fresh->status, (string) $status);
            $this->assertStringContainsString($why, (string) $fresh->error);
            $this->assertNull($fresh->next_retry_at);
        }

        Event::assertDispatched(WebhookFailed::class);
    }

    public function test_a_redirect_is_not_followed(): void
    {
        Http::fake(['*' => Http::response('', 302, ['Location' => 'http://127.0.0.1/internal'])]);
        $this->hooks()->define('billing', $this->endpoint());
        $delivery = $this->hooks()->dispatch('orders.created')[0];

        $this->send($delivery);

        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertStringContainsString('redirects are not followed', $delivery->fresh()->error);
    }

    public function test_a_receiver_that_is_down_is_tried_again_later(): void
    {
        $this->hooks()->define('billing', $this->endpoint());

        Http::fake(['*' => Http::sequence()->push('busy', 500)->push('busy', 502)->push('busy', 503)->push('busy', 408)->push('busy', 425)->push('busy', 429)]);

        foreach ([500, 502, 503, 408, 425, 429] as $status) {
            $delivery = $this->hooks()->dispatch('orders.created')[0];
            $job = $this->send($delivery, 1);

            $fresh = $delivery->fresh();
            $this->assertSame('pending', $fresh->status, (string) $status);
            $this->assertSame($status, $fresh->response_status);
            $this->assertEqualsWithDelta(10, now()->diffInSeconds($fresh->next_retry_at, false), 2, 'the first interval');
            $this->assertNotNull($job);
        }
    }

    public function test_each_retry_waits_for_the_next_interval_and_the_last_one_gives_up(): void
    {
        config(['architect.webhooks.backoff' => [10, 60, 300]]);
        Http::fake(['*' => Http::response('down', 503)]);
        $this->hooks()->define('billing', $this->endpoint());
        $delivery = $this->hooks()->dispatch('orders.created')[0];

        foreach ([[2, 60], [3, 300]] as [$attempt, $wait]) {
            $this->send($delivery, $attempt);
            $this->assertEqualsWithDelta($wait, now()->diffInSeconds($delivery->fresh()->next_retry_at, false), 2, "attempt {$attempt}");
        }

        $this->send($delivery, 4);
        $fresh = $delivery->fresh();
        $this->assertSame('failed', $fresh->status);
        $this->assertStringContainsString('tried 4 times', (string) $fresh->error);
        $this->assertSame(4, (new DeliverWebhook(1))->tries);
    }

    public function test_the_receiver_can_ask_how_long_to_wait(): void
    {
        Http::fake(['*' => Http::response('slow down', 429, ['Retry-After' => '120'])]);
        $this->hooks()->define('billing', $this->endpoint());
        $delivery = $this->hooks()->dispatch('orders.created')[0];

        $this->send($delivery, 1);

        $this->assertEqualsWithDelta(120, now()->diffInSeconds($delivery->fresh()->next_retry_at, false), 2);
    }

    public function test_a_receiver_that_cannot_be_reached_is_retried(): void
    {
        Http::fake(['*' => fn () => throw new ConnectionException('Connection refused')]);
        $this->hooks()->define('billing', $this->endpoint());
        $delivery = $this->hooks()->dispatch('orders.created')[0];

        $this->send($delivery, 1);

        $fresh = $delivery->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertStringContainsString('could not be reached', (string) $fresh->error);
    }

    public function test_a_url_that_is_not_allowed_fails_without_sending(): void
    {
        Http::fake();
        config(['architect.webhooks.allow_private_hosts' => false]);
        $this->hooks()->define('internal', $this->endpoint(['url' => 'https://127.0.0.1/hook']));
        $delivery = $this->hooks()->dispatch('orders.created')[0];

        $this->send($delivery);

        Http::assertNothingSent();
        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertStringContainsString('private or reserved', (string) $delivery->fresh()->error);
    }

    public function test_an_endpoint_that_was_removed_or_switched_off_fails(): void
    {
        Http::fake();
        $this->hooks()->define('billing', $this->endpoint());
        $one = $this->hooks()->dispatch('orders.created')[0];
        $this->hooks()->define('billing', $this->endpoint(['enabled' => false]));
        $two = WebhookDelivery::query()->create(['uuid' => 'u-2', 'endpoint_key' => 'billing', 'endpoint_name' => 'billing', 'host' => 'x', 'event' => 'orders.created', 'payload' => ['a' => 1]]);
        $three = WebhookDelivery::query()->create(['uuid' => 'u-3', 'endpoint_key' => 'gone', 'endpoint_name' => 'gone', 'host' => 'x', 'event' => 'orders.created', 'payload' => ['a' => 1]]);

        foreach ([$two, $three] as $delivery) {
            $this->send($delivery);
            $this->assertSame('failed', $delivery->fresh()->status);
            $this->assertStringContainsString('no longer exists or is switched off', (string) $delivery->fresh()->error);
        }

        Http::assertNothingSent();
        $this->assertNotNull($one);
    }

    public function test_a_job_that_crashes_marks_the_delivery_failed(): void
    {
        $this->hooks()->define('billing', $this->endpoint());
        $delivery = $this->hooks()->dispatch('orders.created')[0];

        (new DeliverWebhook($delivery->id))->failed(new \RuntimeException('worker died'));

        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertStringContainsString('worker died', (string) $delivery->fresh()->error);
    }

    public function test_the_job_retries_on_the_configured_schedule(): void
    {
        config(['architect.webhooks.backoff' => [5, 15], 'architect.webhooks.timeout' => 7]);
        $job = new DeliverWebhook(1);

        $this->assertSame([5, 15], $job->backoff());
        $this->assertSame(3, $job->tries);
        $this->assertSame(17, $job->timeout);
    }

    // ---- tables -----------------------------------------------------------------------------------------------

    public function test_a_table_declares_its_webhooks_and_their_secrets(): void
    {
        $def = GovOrderTable::builder()
            ->webhook('https://a.test/hook', ['created'], 'own-secret', ['X-Key' => 'k'], ['name'], null, 'Orders to A')
            ->webhook('https://b.test/hook')
            ->webhookSecret('table-default', 'previous')
            ->build();

        $this->assertCount(2, $def->webhooks);
        $this->assertSame(['own-secret'], $def->webhooks[0]->secrets);
        $this->assertSame(['table-default', 'previous'], $def->webhooks[1]->secrets, 'the default signs a webhook that has none of its own');
        $this->assertSame(['created', 'updated', 'deleted', 'archived', 'restored'], $def->webhooks[1]->events);
        $this->assertSame([], GovOrderTable::definition()->webhooks);

        foreach ([fn () => GovOrderTable::builder()->webhook(' '), fn () => GovOrderTable::builder()->webhook('https://x.test', []), fn () => GovOrderTable::builder()->webhook('https://x.test', ['bad event!'])] as $bad) {
            try {
                $bad();
                $this->fail('refused');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_table_webhook_is_found_again_by_its_key(): void
    {
        $key = $this->hooks()->tableEndpoints(WebhookTable::definition(), WebhookTable::class, 'gov_orders')[0]->key;

        $this->assertSame('table:Entelechy/Architect/Tests/Webhooks/WebhookTable:0', $key);
        $found = $this->hooks()->find($key);
        $this->assertSame('receiver.test', $found->host());
        $this->assertSame(['table-secret'], $found->secrets);
        $this->assertNull($this->hooks()->find('table:No/Such/Class:0'));
        $this->assertNull($this->hooks()->find('table:Entelechy/Architect/Tests/Webhooks/WebhookTable:9'));
    }

    private function panel(string $table = WebhookTable::class, ?int $edit = null)
    {
        $panel = Livewire::test(FormPanel::class, ['definitionClass' => $table]);

        return $edit === null ? $panel->call('openCreate', $table) : $panel->call('openEdit', $table, $edit);
    }

    public function test_creating_and_editing_through_the_form_send_webhooks(): void
    {
        $this->panel()->set('form.name', 'Brand new')->set('form.amount', 70)->call('submit');
        $this->panel(edit: 1)->set('form.name', 'Renamed')->call('submit');

        [$created, $updated] = $this->deliveries();
        $this->assertSame('gov_orders.created', $created->event);
        $this->assertSame(['id' => 3, 'name' => 'Brand new', 'amount' => 70], array_intersect_key($created->payload['data']['record'], array_flip(['id', 'name', 'amount'])));
        $this->assertSame(3, $created->payload['data']['id']);
        $this->assertSame(['id' => (string) $this->user->id], $created->payload['data']['actor']);
        $this->assertSame('gov_orders', $created->payload['data']['resource']);
        $this->assertSame('gov_orders.updated', $updated->event);
        $this->assertSame('Renamed', $updated->payload['data']['changes']['name']);
        $this->assertSame('Renamed', $updated->payload['data']['record']['name']);
    }

    public function test_the_events_a_table_asked_for_are_the_only_ones_sent(): void
    {
        $this->panel(WebhookCreatedOnlyTable::class)->set('form.name', 'N')->set('form.amount', 1)->call('submit');
        $this->panel(WebhookCreatedOnlyTable::class, 1)->set('form.name', 'M')->call('submit');

        $this->assertSame(['gov_orders.created'], $this->deliveries()->pluck('event')->all());
    }

    public function test_archive_delete_and_restore_send_webhooks_and_the_record_is_kept_for_the_ones_that_remove_it(): void
    {
        $table = fn () => Livewire::test(Engine::class, ['definitionClass' => WebhookTable::class]);

        $table()->call('archive', 1);
        $table()->call('restore', 1);
        $table()->call('delete', 2);

        $events = $this->deliveries();
        $this->assertSame(['gov_orders.archived', 'gov_orders.restored', 'gov_orders.deleted'], $events->pluck('event')->all());
        $this->assertSame('First', $events[0]->payload['data']['record']['name'], 'the record as it was before it was archived');
        $this->assertSame('Second', $events[2]->payload['data']['record']['name'], 'the record as it was before it was deleted');
        $this->assertSame(2, $events[2]->payload['data']['id']);
    }

    public function test_inline_edits_and_bulk_archive_send_webhooks(): void
    {
        Livewire::test(Engine::class, ['definitionClass' => WebhookInlineTable::class])->call('saveRow', 1, ['name' => 'Inline', 'amount' => 3]);
        Livewire::test(Engine::class, ['definitionClass' => WebhookTable::class])->set('selected', [1, 2])->call('bulkAction', 'archive');

        $this->assertSame(['gov_orders.updated', 'gov_orders.archived', 'gov_orders.archived'], $this->deliveries()->pluck('event')->all());
        $this->assertSame('Inline', $this->deliveries()[1]->payload['data']['record']['name'], 'the archived record is the one as it stood');
    }

    public function test_a_queued_bulk_action_sends_webhooks_as_it_goes(): void
    {
        $context = app(QueueManager::class)->capture($this->user)->toArray();
        $job = new RunQueuedBulkAction(WebhookTable::class, 'archive', [1, 2], null, $context, 'bulk-w1', 1);

        $job->handle(app(QueueManager::class));

        $this->assertSame(['gov_orders.archived', 'gov_orders.archived'], $this->deliveries()->pluck('event')->all());
    }

    public function test_a_clone_sends_created(): void
    {
        Livewire::test(Engine::class, ['definitionClass' => WebhookCloneTable::class])->call('handleRowAction', 'clone', 1);

        $this->assertSame(['gov_orders.created'], $this->deliveries()->pluck('event')->all());
        $this->assertSame(3, $this->deliveries()[0]->payload['data']['id']);
    }

    public function test_redacted_and_restricted_columns_never_leave(): void
    {
        $this->panel(WebhookGuardedTable::class)->set('form.name', 'N')->set('form.amount', 1)->set('form.secret_note', 'hush')->call('submit');

        $payload = $this->deliveries()[0]->payload['data'];
        $this->assertArrayHasKey('name', $payload['record']);
        $this->assertArrayNotHasKey('secret_note', $payload['record'], 'redacted');
        $this->assertArrayNotHasKey('secret_note', $payload['changes']);
        $this->assertStringNotContainsString('hush', json_encode($payload));
    }

    public function test_an_endpoint_trims_a_table_events_record_too(): void
    {
        $this->panel(WebhookTrimmedTable::class)->set('form.name', 'N')->set('form.amount', 1)->call('submit');

        $this->assertSame(['name' => 'N'], $this->deliveries()[0]->payload['data']['changes']);
        $this->assertSame(['name'], array_keys($this->deliveries()[0]->payload['data']['record']));
    }

    public function test_endpoints_in_config_get_table_events_too(): void
    {
        $this->hooks()->define('all-orders', $this->endpoint(['events' => ['gov_orders.created']]));

        $this->panel(GovOrderTable::class)->set('form.name', 'N')->set('form.amount', 1)->call('submit');

        $this->assertSame(['all-orders'], $this->deliveries()->pluck('endpoint_name')->all());
    }

    public function test_a_table_with_no_webhook_sends_and_stores_nothing(): void
    {
        $this->panel(GovOrderTable::class)->set('form.name', 'N')->set('form.amount', 1)->call('submit');

        $this->assertSame(0, WebhookDelivery::count());
        Queue::assertNothingPushed();
    }

    public function test_a_webhook_problem_never_undoes_the_save(): void
    {
        Schema::drop('architect_webhook_deliveries');

        $this->panel()->set('form.name', 'Still saved')->set('form.amount', 5)->call('submit');

        $this->assertSame('Still saved', GovOrder::latest('id')->first()->name);
    }

    public function test_an_approved_change_is_sent_as_the_change_with_the_approver_as_actor(): void
    {
        $approver = $this->user(['name' => 'Max', 'role' => 'ops']);
        $this->roles(['clerk' => ['permissions' => ['orders.*']], 'ops' => ['permissions' => ['orders.*', 'architect.webhooks.manage', 'orders.approve']]]);
        $service = app(ApprovalService::class);
        $definition = WebhookApprovalTable::definition();
        $request = $service->hold(WebhookApprovalTable::class, $definition, app($definition->dataModelClass), $this->user, 'update', 1, ['name' => 'Approved name', 'amount' => 10]);
        $this->assertInstanceOf(ApprovalRequest::class, $request);

        $this->assertSame(['gov_orders.approval_requested'], $this->deliveries()->pluck('event')->all());
        $this->assertSame('Clara', $this->deliveries()[0]->payload['data']['request']['requested_by']);
        $this->assertSame('pending', $this->deliveries()[0]->payload['data']['request']['status']);

        $service->approve($request, $approver, 'ok');

        $events = $this->deliveries()->pluck('event')->all();
        $this->assertSame(['gov_orders.approval_requested', 'gov_orders.updated', 'gov_orders.approval_approved'], $events);
        $updated = $this->deliveries()[1]->payload['data'];
        $this->assertSame(['id' => (string) $approver->id], $updated['actor']);
        $this->assertSame($request->id, $updated['approved_request']);
        $this->assertSame('Approved name', $updated['record']['name']);
    }

    // ---- the log, the commands, the doctor --------------------------------------------------------------------

    private function logged(int $n = 3): void
    {
        $this->hooks()->define('billing', $this->endpoint(['events' => ['*.*']]));

        foreach (range(1, $n) as $i) {
            $this->hooks()->dispatch('orders.created', ['n' => $i]);
        }
    }

    public function test_the_log_needs_its_permission(): void
    {
        $this->logged();

        Livewire::test(WebhookDeliveries::class)->assertForbidden();
    }

    public function test_the_log_lists_filters_shows_and_redelivers(): void
    {
        app('translator')->addLines(['architect.webhook_redelivery_queued' => 'Queued to be sent again.'], 'en', 'architect');

        $this->logged(3);
        WebhookDelivery::query()->orderBy('id')->first()->update(['status' => 'failed', 'error' => 'The receiver answered 404.']);
        WebhookDelivery::query()->orderByDesc('id')->first()->update(['status' => 'delivered']);
        $this->actingAs($this->user(['name' => 'Ops', 'role' => 'ops']));

        $log = Livewire::test(WebhookDeliveries::class)
            ->assertSeeHtml('data-delivery-status="failed"')
            ->assertSeeHtml('data-delivery-status="delivered"')
            ->assertSeeHtml('data-delivery-status="pending"')
            ->assertSee('The receiver answered 404.')
            ->assertSee('to billing (receiver.test)', false);

        $log->set('status', 'failed')->assertSeeHtml('data-delivery-status="failed"')->assertDontSeeHtml('data-delivery-status="delivered"');
        $log->set('status', '')->call('show', 1)->assertSeeHtml('data-webhook-payload')->assertSee('orders.created');

        $failed = WebhookDelivery::query()->where('status', 'failed')->first();
        $log->call('redeliver', $failed->id)->assertSet('message', 'Queued to be sent again.');
        $this->assertSame('pending', $failed->fresh()->status);
    }

    public function test_the_log_can_be_limited_and_paged(): void
    {
        $this->logged(20);
        $this->hooks()->define('other', $this->endpoint(['events' => ['*.*']]));
        $this->hooks()->dispatch('invoices.paid', [], 'other');
        $this->actingAs($this->user(['name' => 'Ops', 'role' => 'ops']));

        $page = Livewire::test(WebhookDeliveries::class, ['endpoint' => 'billing']);
        $this->assertSame(15, substr_count($page->html(), 'data-delivery-id='));
        $page->call('more');
        $this->assertSame(20, substr_count($page->html(), 'data-delivery-id='), 'the other endpoint is not listed');

        $orders = Livewire::test(WebhookDeliveries::class, ['resource' => 'orders']);
        $this->assertStringNotContainsString('invoices.paid', $orders->html());
        $orders->assertSeeHtml('data-delivery-id');
    }

    public function test_the_log_can_refresh_itself(): void
    {
        $this->actingAs($this->user(['name' => 'Ops', 'role' => 'ops']));

        $this->assertStringContainsString('wire:poll.3s', Livewire::test(WebhookDeliveries::class, ['poll' => 3])->html());
        $this->assertStringNotContainsString('wire:poll', Livewire::test(WebhookDeliveries::class)->html());
    }

    public function test_the_log_says_when_there_is_nothing(): void
    {
        $this->actingAs($this->user(['name' => 'Ops', 'role' => 'ops']));

        Livewire::test(WebhookDeliveries::class)->assertSeeHtml('data-webhooks-empty');
    }

    public function test_the_commands_list_retry_and_prune(): void
    {
        $this->logged(2);
        $failed = WebhookDelivery::query()->first();
        $failed->update(['status' => 'failed']);
        $old = WebhookDelivery::query()->create(['uuid' => 'old-1', 'endpoint_key' => 'billing', 'endpoint_name' => 'billing', 'host' => 'x', 'event' => 'a.b', 'payload' => [], 'status' => 'delivered', 'created_at' => now()->subDays(60)]);
        $stuck = WebhookDelivery::query()->create(['uuid' => 'old-2', 'endpoint_key' => 'billing', 'endpoint_name' => 'billing', 'host' => 'x', 'event' => 'a.b', 'payload' => [], 'status' => 'pending', 'created_at' => now()->subDays(60)]);

        $this->artisan('architect:webhooks:list')->expectsOutputToContain('billing')->assertSuccessful();
        $this->artisan('architect:webhooks:retry')->assertExitCode(2);
        $this->artisan('architect:webhooks:retry', ['--failed' => true])->expectsOutput('1 delivery queued to be sent again.')->assertSuccessful();
        $this->artisan('architect:webhooks:retry', ['delivery' => 9999])->assertFailed();
        $this->artisan('architect:webhooks:prune')->expectsOutput('1 old delivery removed.')->assertSuccessful();

        $this->assertNull(WebhookDelivery::find($old->id));
        $this->assertNotNull(WebhookDelivery::find($stuck->id), 'a delivery still waiting is kept');
        $this->artisan('architect:webhooks:prune', ['--days' => 0])->assertExitCode(2);
    }

    public function test_the_doctor_reports_what_would_not_work(): void
    {
        config(['architect.queues.connection' => 'sync', 'architect.queues.exports.disk' => 'nowhere', 'architect.webhooks.backoff' => [0, 'x'], 'architect.webhooks.endpoints' => ['bad' => ['url' => 'ftp://x.test']]]);
        Schema::drop('architect_webhook_deliveries');

        $found = implode("\n", (new IntegrationsAuditor)->findings());

        $this->assertStringContainsString("queue connection is 'sync'", $found);
        $this->assertStringContainsString("disk ('nowhere')", $found);
        $this->assertStringContainsString('backoff must be a list of seconds', $found);
        $this->assertStringContainsString('architect_webhook_deliveries table does not exist', $found);
        $this->assertStringContainsString("'bad'", $found);
    }

    public function test_the_doctor_is_quiet_when_all_is_well(): void
    {
        config(['architect.queues.connection' => 'database']);

        $this->assertSame([], (new IntegrationsAuditor)->findings());
    }
}

class WebhookTable extends GovOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return static::builder()->title('Webhook orders')->bulkActions(archive: true)
            ->webhook('https://receiver.test/hook', secret: 'table-secret')->build();
    }
}

final class WebhookCreatedOnlyTable extends WebhookTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->title('Webhook orders')->webhook('https://receiver.test/hook', ['created'], 'table-secret')->build();
    }
}

final class WebhookInlineTable extends WebhookTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->title('Webhook orders')->formMode(create: 'slide-over', modify: 'inline')->webhook('https://receiver.test/hook', secret: 'table-secret')->build();
    }
}

final class WebhookCloneTable extends WebhookTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->title('Webhook orders')->clonable()->webhook('https://receiver.test/hook', secret: 'table-secret')->build();
    }
}

final class WebhookTrimmedTable extends WebhookTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->title('Webhook orders')->webhook('https://receiver.test/hook', ['created'], 'table-secret', only: ['name'])->build();
    }
}

final class WebhookGuardedTable extends WebhookTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->title('Webhook orders')
            ->column(Column::make('secret_note')->label('Note')->type('text')->redact())
            ->webhook('https://receiver.test/hook', ['created'], 'table-secret')->build();
    }
}

final class WebhookApprovalTable extends WebhookTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->title('Webhook orders')->requiresApproval(true, 'orders.approve')
            ->webhook('https://receiver.test/hook', ['*'], 'table-secret')->build();
    }
}
