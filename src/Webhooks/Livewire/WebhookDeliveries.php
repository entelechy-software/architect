<?php

declare(strict_types=1);

namespace Entelechy\Architect\Webhooks\Livewire;

use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Support\ArchitectUser;
use Entelechy\Architect\Webhooks\WebhookDelivery;
use Entelechy\Architect\Webhooks\WebhookManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The delivery log: every webhook Architect has sent, how it went, what was sent, and a button to send it again.
 *
 *   <livewire:architect-webhook-deliveries />
 *
 * Seeing the log, and redelivering, need the permission node in `architect.webhooks.permission`, answered by your permission
 * resolver. Payloads can hold record data, so give the node only to people who may see it. The page can be limited to one
 * endpoint (`endpoint="billing"`) or one table's events (`resource="orders"`).
 */
class WebhookDeliveries extends Component
{
    public ?string $endpoint = null;

    public ?string $resource = null;

    #[Url(as: 'webhook-status')]
    public string $status = '';

    public ?int $open = null;

    public ?string $message = null;

    public int $limit = 15;

    /** Seconds between refreshes, for a log left open while webhooks are being sent (null: no refresh). */
    public ?int $poll = null;

    public function mount(?string $endpoint = null, ?string $resource = null, ?int $poll = null): void
    {
        $this->endpoint = $endpoint;
        $this->resource = $resource;
        $this->poll = $poll !== null && $poll > 0 ? $poll : null;
        $this->authorise();
    }

    public function show(int $id): void
    {
        $this->open = $this->open === $id ? null : $id;
    }

    public function more(): void
    {
        $this->limit += 15;
    }

    public function redeliver(int $id): void
    {
        $this->authorise();
        $delivery = $this->query()->find($id);

        if ($delivery === null) {
            $this->message = __('architect::architect.webhook_delivery_missing');

            return;
        }

        app(WebhookManager::class)->redeliver($delivery);
        $this->message = __('architect::architect.webhook_redelivery_queued');
    }

    public function render(): View
    {
        $this->authorise();
        $query = $this->query()->orderByDesc('id');

        if (in_array($this->status, [WebhookDelivery::PENDING, WebhookDelivery::DELIVERED, WebhookDelivery::FAILED], true)) {
            $query->where('status', $this->status);
        }

        $deliveries = $query->limit($this->limit + 1)->get();

        return view('architect::webhooks.deliveries', [
            'deliveries' => $deliveries->take($this->limit),
            'hasMore' => $deliveries->count() > $this->limit,
            'counts' => $this->query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all(),
        ]);
    }

    /** @return Builder<WebhookDelivery> */
    private function query(): Builder
    {
        $query = WebhookDelivery::query();

        if ($this->endpoint !== null) {
            $query->where('endpoint_name', $this->endpoint);
        }

        if ($this->resource !== null) {
            $query->where('event', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $this->resource).'.%');
        }

        return $query;
    }

    private function authorise(): void
    {
        $node = (string) config('architect.webhooks.permission', 'architect.webhooks.manage');

        abort_unless($node === '' || app(PermissionResolver::class)->can(ArchitectUser::current(), $node), 403);
    }
}
